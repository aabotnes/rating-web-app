<?php
declare(strict_types=1);

/*
 * Merge the users of AbotVault, the planner and AbotRate into one shared login.
 * The same script is in all three apps; run it from any of them. See SHARED-LOGIN.md.
 *
 *   php bin/merge-accounts.php \
 *       --shared=/volume1/abot-accounts/accounts.sqlite \
 *       --app=vault=/volume1/abotvault-data/abotvault.sqlite \
 *       --app=planner=/volume1/planner-data/planner.sqlite \
 *       --app=rating=/volume1/rating-data/rating.sqlite \
 *       [--same=old@example.com=new@example.com]   (one person with two emails; repeat as needed)
 *       [--apply]
 *
 * Without --apply it only prints what it would do and changes nothing.
 * With --apply it first copies every database it reads or writes into a backups folder next to
 * the shared database, then writes the shared database. The apps' own databases are only read:
 * nothing in them changes, so switching shared login off again brings everything back as it was.
 *
 * Rules:
 * - Users with the same email (any letter case) in several apps become one account.
 * - The account keeps the username and password from the app they signed in to most recently.
 *   Their passwords from the other apps keep working once: the first one they use becomes their
 *   only password from then on, so nobody is locked out.
 * - Two different people (different emails) with the same username: the one seen later gets a
 *   number added in the shared login (e.g. ola2). They can always sign in with their email.
 * - Approval stays per app; with auto_approve on, being approved in one app approves the next.
 * - Running it again is safe: accounts and links that already exist are left as they are.
 */

if (PHP_SAPI !== 'cli') {
    exit("Run this from the command line.\n");
}
require __DIR__ . '/../src/SharedLogin.php';

$shared = null;
$apps = [];
$same = [];
$apply = false;
foreach (array_slice($argv, 1) as $arg) {
    if ($arg === '--apply') {
        $apply = true;
    } elseif (str_starts_with($arg, '--shared=')) {
        $shared = substr($arg, 9);
    } elseif (preg_match('/^--app=([a-z]+)=(.+)$/', $arg, $m)) {
        $apps[$m[1]] = $m[2];
    } elseif (preg_match('/^--same=([^=]+)=(.+)$/', $arg, $m)) {
        $same[mb_strtolower($m[1])] = mb_strtolower($m[2]);
    } else {
        fail("Unknown argument: $arg");
    }
}
if ($shared === null || $apps === []) {
    fail('Give --shared=<file> and at least one --app=<name>=<database file>. See the top of this file.');
}
foreach ($apps as $name => $file) {
    if (!is_file($file)) {
        fail("No database at $file (app $name).");
    }
}

function fail(string $msg): never
{
    fwrite(STDERR, "Error: $msg\n");
    exit(1);
}

function open(string $file, bool $readOnly): PDO
{
    $pdo = new PDO('sqlite:' . $file, null, null, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $pdo->exec('PRAGMA busy_timeout = 10000');
    if ($readOnly) {
        $pdo->exec('PRAGMA query_only = ON');
    } else {
        $pdo->exec('PRAGMA foreign_keys = ON');
        $pdo->exec('PRAGMA journal_mode = WAL');
    }
    return $pdo;
}

$out = [];
$say = static function (string $line) use (&$out): void {
    $out[] = $line;
    echo $line, "\n";
};

// ------------------------------------------------------------------ read every app's users
$people = []; // email => list of users
foreach ($apps as $app => $file) {
    $rows = open($file, true)->query('SELECT * FROM users ORDER BY id')->fetchAll();
    $say(sprintf('%-8s %3d users in %s', $app, count($rows), $file));
    foreach ($rows as $u) {
        $u['app'] = $app;
        $email = mb_strtolower(trim((string) $u['email']));
        $email = $same[$email] ?? $email;
        $people[$email][] = $u;
    }
}
$say('');
foreach ($people as $email => $users) {
    $appsSeen = array_count_values(array_column($users, 'app'));
    foreach ($appsSeen as $app => $count) {
        if ($count > 1) {
            fail("$email would have $count users in $app (from --same). Merge them in $app first, or drop that --same.");
        }
    }
}

// ------------------------------------------------------------------ plan
$sharedDb = is_file($shared) ? open($shared, true) : null;
$existing = [];
$takenNames = [];
if ($sharedDb !== null && $sharedDb->query("SELECT 1 FROM sqlite_master WHERE name = 'accounts'")->fetchColumn()) {
    foreach ($sharedDb->query('SELECT * FROM accounts') as $a) {
        $existing[mb_strtolower($a['email'])] = $a;
        $takenNames[mb_strtolower($a['username'])] = mb_strtolower($a['email']);
    }
}

$plan = [];
$merged = $renamed = 0;
$lastSeen = static fn (array $u): string => (string) ($u['last_login_at'] ?? '') ?: (string) $u['created_at'];
foreach ($people as $email => $users) {
    usort($users, static fn ($a, $b) => strcmp($lastSeen($b), $lastSeen($a))); // most recent first
    $main = $users[0];
    $account = $existing[$email] ?? null;
    if ($account === null) {
        // Prefer a username this person already has in one of the apps.
        $username = null;
        foreach ($users as $u) {
            if (!isset($takenNames[mb_strtolower($u['username'])])) {
                $username = (string) $u['username'];
                break;
            }
        }
        if ($username === null) {
            for ($n = 2; isset($takenNames[mb_strtolower($main['username'] . $n)]); $n++);
            $username = $main['username'] . $n;
            $renamed++;
            $say("RENAMED  {$main['username']} ({$email}) is taken by someone else: shared username is $username (signing in by email always works)");
        }
        $takenNames[mb_strtolower($username)] = $email;
    }
    $hashes = array_values(array_unique(array_map(static fn ($u) => (string) $u['password_hash'], $users)));
    if (count($users) > 1) {
        $merged++;
        $list = implode(', ', array_map(static fn ($u) => "{$u['app']}:{$u['username']} ({$u['status']})", $users));
        $pw = count($hashes) > 1 ? count($hashes) . ' different passwords, all work once' : 'same password';
        $say("MERGE    $email  <=  $list; $pw");
    }
    $plan[] = ['email' => $email, 'users' => $users, 'account' => $account, 'username' => $username ?? $account['username'],
               'hashes' => $hashes, 'main' => $main];
}

// People who may be the same person under two emails: tell, but do not guess.
$byName = [];
foreach ($people as $email => $users) {
    foreach ($users as $u) {
        $byName[mb_strtolower((string) $u['username'])][$email] = true;
        $byName['name:' . mb_strtolower(trim((string) $u['display_name']))][$email] = true;
    }
}
$told = [];
foreach ($byName as $key => $emails) {
    $set = array_keys($emails);
    sort($set);
    if (count($emails) > 1 && !isset($told[implode(',', $set)])) {
        $told[implode(',', $set)] = true;
        $label = str_starts_with($key, 'name:') ? 'display name "' . substr($key, 5) . '"' : "username \"$key\"";
        $say("CHECK    same $label under different emails: " . implode(', ', array_keys($emails))
            . '. If it is one person, run again with --same=<other email>=<email to keep>.');
    }
}

$say('');
$say(sprintf('%d people in total, %d merged from several apps, %d usernames changed in the shared login.',
    count($plan), $merged, $renamed));

if (!$apply) {
    $say('');
    $say('Nothing was changed. Run again with --apply to do it.');
    exit(0);
}

// ------------------------------------------------------------------ backups first
$stamp = date('Ymd-His');
$backupDir = dirname($shared) . '/backups/' . $stamp;
for ($n = 2; is_dir($backupDir); $n++) {
    $backupDir = dirname($shared) . '/backups/' . $stamp . '-' . $n;
}
if (!is_dir($backupDir) && !mkdir($backupDir, 0770, true)) {
    fail("Cannot create the backup folder $backupDir");
}
$toBackup = $apps + (is_file($shared) ? ['shared' => $shared] : []);
foreach ($toBackup as $name => $file) {
    $target = $backupDir . '/' . $name . '-' . basename($file);
    // VACUUM INTO makes a consistent copy even while the app is in use.
    open($file, false)->exec('VACUUM INTO ' . (new PDO('sqlite::memory:'))->quote($target));
    if (!is_file($target) || filesize($target) === 0) {
        fail("Backup of $file failed; nothing was changed.");
    }
    $say("Backed up $file -> $target");
}

// ------------------------------------------------------------------ write the shared login
$dir = dirname($shared);
if (!is_dir($dir) && !mkdir($dir, 0770, true)) {
    fail("Cannot create $dir");
}
$db = open($shared, false);
$db->exec(App\SharedLogin::SCHEMA);
$db->beginTransaction();
try {
    $insertAccount = $db->prepare('INSERT INTO accounts (username, email, password_hash, legacy_hashes, display_name) VALUES (?, ?, ?, ?, ?)');
    $addLegacy = $db->prepare('UPDATE accounts SET legacy_hashes = ? WHERE id = ?');
    $link = $db->prepare(
        'INSERT INTO account_links (account_id, app, user_id, active) VALUES (?, ?, ?, ?)
         ON CONFLICT (app, user_id) DO UPDATE SET active = excluded.active'
    );
    foreach ($plan as $p) {
        if ($p['account'] === null) {
            $main = $p['main'];
            $legacy = array_values(array_diff($p['hashes'], [(string) $main['password_hash']]));
            $insertAccount->execute([$p['username'], $p['email'], $main['password_hash'], json_encode($legacy), $main['display_name']]);
            $accountId = (int) $db->lastInsertId();
        } else {
            // Already in the shared login (signed in since it was switched on): keep its password,
            // let the passwords from apps not linked yet work once too.
            $accountId = (int) $p['account']['id'];
            $legacy = json_decode((string) $p['account']['legacy_hashes'], true) ?: [];
            $linked = $db->prepare('SELECT app FROM account_links WHERE account_id = ?');
            $linked->execute([$accountId]);
            $linkedApps = $linked->fetchAll(PDO::FETCH_COLUMN);
            foreach ($p['users'] as $u) {
                if (!in_array($u['app'], $linkedApps, true) && $u['password_hash'] !== $p['account']['password_hash']) {
                    $legacy[] = (string) $u['password_hash'];
                }
            }
            $addLegacy->execute([json_encode(array_values(array_unique($legacy))), $accountId]);
        }
        foreach ($p['users'] as $u) {
            $link->execute([$accountId, $u['app'], (int) $u['id'], $u['status'] === 'active' ? 1 : 0]);
        }
    }
    $db->commit();
} catch (Throwable $e) {
    $db->rollBack();
    fail('Stopped, nothing was written: ' . $e->getMessage());
}

$say('');
$say("Done. The shared login is in $shared. Report saved next to the backups.");
file_put_contents($backupDir . '/merge-report.txt', implode("\n", $out) . "\n");

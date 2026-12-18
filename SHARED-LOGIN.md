# One login for all the Abot apps

AbotVault, the planner (Abotime) and AbotRate can share one login: sign in to one of them and you are
signed in to all three, sign out of one and you are signed out of all three. The same file is in all
three repositories.

**It is off until you switch it on**, and switching it off again brings back the old separate logins.

## How it works

- Each app keeps its own users, approvals and data, exactly as today.
- A small shared database (`accounts.sqlite`) holds one account per person (username, email,
  password) and which user that person is in each app.
- Signing in sets a cookie on `abotnas.myds.me`, which all the apps' subdomains can read. So all
  apps must run on a subdomain of the same domain (`vault.abotnas.myds.me`, `time.abotnas.myds.me`,
  and e.g. `rate.abotnas.myds.me`).
- Someone who signs in to an app they have never used gets a user there automatically. With
  `auto_approve` on, they are approved straight away if they are approved in another app; brand-new
  people still wait for your approval.
- Changing your password (in settings or with a reset link) changes it for all apps.

## Merging the users who already exist

`bin/merge-accounts.php` builds the shared database from the three apps' users. It only **reads** the
apps' databases; it never changes them.

- Same email (any letter case) in several apps = one person, one account.
- The account keeps the username and password from the app they used most recently. Their old
  passwords from the other apps each work once: the first one they use becomes their only password.
  Nobody is locked out.
- Two different people (different emails) with the same username: the second one gets a number in
  the shared login (e.g. `ola2`). They can still sign in to their own app with their old username,
  and anywhere with their email.
- It lists people who might be one person under two emails (same username or name). It does not
  guess: if they are, run it again with `--same=other@email=email.to@keep`.
- Without `--apply` it changes nothing and only prints the plan. With `--apply` it first copies every
  database into `backups/<date-time>/` next to the shared database, then writes. Running it again
  is safe.

## Switching it on

Do this **after the julebrus test on 19 December**, when nobody is in the middle of a game.

1. **Shared folder.** In DSM, Control Panel › Shared Folder, create `abot-accounts` (outside `/web`).
   Give the `http` user read/write (same as the apps' data folders). If your Web Station PHP profile
   has *open_basedir* set, add `/volume1/abot-accounts` to it.
2. **Update all three apps** with the new version (package and unzip as usual). Nothing changes yet.
3. **Dry run.** Over SSH (or a one-off DSM Task Scheduler script), with the data folders from each
   app's `config.php` (`data_dir`):

   ```sh
   php82 /volume1/web/rating/bin/merge-accounts.php \
     --shared=/volume1/abot-accounts/accounts.sqlite \
     --app=vault=/volume1/<vault data_dir>/abotvault.sqlite \
     --app=planner=/volume1/<planner data_dir>/planner.sqlite \
     --app=rating=/volume1/rating-data/rating.sqlite
   ```

   Read the list: who gets merged, any renamed usernames, any "CHECK" lines.
4. **Merge.** Run the same command with `--apply` at the end. It prints where the backups went.
5. **Switch on**, in each app's `config.php`, with that app's own name:

   ```php
   'shared_login' => [
       'db'            => '/volume1/abot-accounts/accounts.sqlite',
       'app'           => 'vault',            // vault | planner | rating
       'cookie_domain' => 'abotnas.myds.me',
       'auto_approve'  => true,
   ],
   ```

6. **Test.** Sign in to one app, open the other two: you should be signed in. Sign out in one, reload
   another: you should be signed out. Everyone signs in once more after the switch (the old
   "remember me" cookies of each app are no longer used).

## Switching it off again

Set `'shared_login' => null` in each `config.php`. Each app uses its own users again. Each person's
password in an app is the latest one they used there while shared login was on. The backups from
step 4 hold everything as it was before.

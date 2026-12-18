<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Games;
use App\ItemPictures;
use App\Request;
use App\Results;
use App\Scale;
use App\Session;

final class GameController extends Controller
{
    /** @return array{0: array, 1: array} game, user — anyone in the game may look. */
    private function load(string $id): array
    {
        $user = $this->requireUser();
        $game = Games::find((int) $id);
        if ($game === null) {
            $this->notFound();
        }
        if (!Games::canView($game, $user)) {
            $this->forbidden();
        }
        return [$game, $user];
    }

    /** @return array{0: array, 1: array} only the host. */
    private function owned(string $id): array
    {
        [$game, $user] = $this->load($id);
        if (!Games::isOwner($game, $user)) {
            $this->forbidden();
        }
        return [$game, $user];
    }

    private function back(array $game, string $fallback = ''): never
    {
        $to = Request::input('back');
        $base = '/g/' . $game['id'];
        redirect(in_array($to, ['setup', 'play', 'results'], true) ? $base . ($to === 'play' ? '' : '/' . $to) : $base . $fallback);
    }

    public function create(): void
    {
        $user = $this->requireUser();
        $id = Games::create($user, Request::input('template', 'blank'));
        redirect('/g/' . $id . '/setup');
    }

    /** The game's main page: setup, play or results, depending on where it is. */
    public function show(string $id): void
    {
        [$game, $user] = $this->load($id);
        Session::set('back_to', ['path' => '/g/' . $game['id'], 'label' => $game['name']]);
        if ($game['status'] === 'finished') {
            $this->results($id);
            return;
        }
        if ($game['status'] === 'setup') {
            if (Games::isOwner($game, $user)) {
                redirect('/g/' . $game['id'] . '/setup');
            }
            $this->view('game/lobby', ['title' => $game['name'], 'game' => $game, 'user' => $user,
                'people' => Games::participants((int) $game['id'])]);
            return;
        }
        $people = Games::participants((int) $game['id']);
        $current = Games::current($game);
        $this->view('game/play', [
            'title'   => $game['name'],
            'game'    => $game,
            'user'    => $user,
            'isOwner' => Games::isOwner($game, $user),
            'items'   => Games::items((int) $game['id'], true),
            'people'  => $people,
            'mine'    => Games::ratableBy($game, $user, $people),
            'current' => $current,
            'done'    => $current ? Games::doneFor($game, (int) $current['id']) : [],
            'criteria' => Games::criteria((int) $game['id']),
            'itemResult' => $current && (int) $game['show_item_result'] === 1 ? Results::compute($game, [(int) $current['id']]) : null,
            'version' => Games::version((int) $game['id']),
        ]);
    }

    /** Online screens ask every few seconds whether anything changed. */
    public function state(string $id): void
    {
        [$game] = $this->load($id);
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        $this->json(['v' => Games::version((int) $game['id'])]);
    }

    public function setup(string $id): void
    {
        [$game, $user] = $this->owned($id);
        Session::set('back_to', ['path' => '/g/' . $game['id'], 'label' => $game['name']]);
        $link = Games::link((int) $game['id']);
        $this->view('game/setup', [
            'title'    => $game['name'],
            'game'     => $game,
            'user'     => $user,
            'items'    => Games::items((int) $game['id']),
            'people'   => Games::participants((int) $game['id']),
            'criteria' => Games::criteria((int) $game['id']),
            'link'     => $link,
            'linkUrl'  => $link ? absolute_url('/join/' . $link['token']) : null,
            'rated'    => (int) \App\App::db()->value('SELECT COUNT(*) FROM ratings r JOIN items i ON i.id = r.item_id WHERE i.game_id = ?', [$game['id']]),
        ]);
    }

    public function update(string $id): void
    {
        [$game] = $this->owned($id);
        $db = \App\App::db();
        $errors = [];
        $name = trim(Request::input('name'));
        if ($name === '' || mb_strlen($name) > Games::NAME_MAX) {
            $errors[] = t('game.err_name', ['max' => Games::NAME_MAX]);
        }
        $scale = Scale::fromInput(Request::input('scale'), Request::input('scale_min'), Request::input('scale_max'),
            Request::input('scale_step'), Request::input('scale_tiers'));
        if ($scale === null) {
            $errors[] = t('game.err_scale');
        }
        $pick = static fn (string $k, array $ok, string $d): string => in_array(Request::input($k), $ok, true) ? Request::input($k) : $d;

        // Criteria: rename, reweigh, remove, add.
        $names = (array) ($_POST['crit_name'] ?? []);
        $weightsIn = (array) ($_POST['crit_weight'] ?? []);
        $remove = array_map('intval', (array) ($_POST['crit_remove'] ?? []));
        $existing = Games::criteria((int) $game['id']);
        $keep = array_filter($existing, static fn ($c) => !in_array((int) $c['id'], $remove, true));
        $newName = trim(Request::input('crit_new'));
        if (!$keep && $newName === '') {
            $errors[] = t('game.err_criteria');
        }
        if ($errors) {
            back_with($errors, $_POST);
        }

        // A changed scale would leave scores outside it: only allowed before anyone has rated.
        $rated = (int) $db->value('SELECT COUNT(*) FROM ratings r JOIN items i ON i.id = r.item_id WHERE i.game_id = ?', [$game['id']]);
        $scaleJson = Scale::encode($scale);
        if ($rated > 0 && $scaleJson !== Scale::encode($game['scale_def'])) {
            $scaleJson = Scale::encode($game['scale_def']);
            Session::flash('errors', [t('game.scale_locked')]);
        }

        $db->transaction(function () use ($db, $game, $name, $scaleJson, $pick, $names, $weightsIn, $remove, $existing, $newName) {
            $db->update('games', [
                'name'          => $name,
                'description'   => mb_substr(trim(Request::input('description')), 0, 500) ?: null,
                'item_noun'     => mb_substr(trim(Request::input('item_noun')), 0, 30) ?: null,
                'mode'          => $pick('mode', ['physical', 'online'], $game['mode']),
                'scale'         => $scaleJson,
                'item_order'    => $pick('item_order', ['fixed', 'random', 'free'], $game['item_order']),
                'turn_order'    => $pick('turn_order', ['free', 'fixed', 'random'], $game['turn_order']),
                'reveal'        => $pick('reveal', ['each', 'end'], $game['reveal']),
                'result_method' => $pick('result_method', ['average', 'median', 'total'], $game['result_method']),
                'blind'         => Request::input('blind') === '1' ? 1 : 0,
                'updated_at'    => gmdate('Y-m-d H:i:s'),
            ], 'id = :id', ['id' => $game['id']]);
            foreach ($existing as $c) {
                $cid = (int) $c['id'];
                if (in_array($cid, $remove, true)) {
                    $db->run('DELETE FROM criteria WHERE id = ?', [$cid]);
                    continue;
                }
                $n = trim((string) ($names[$cid] ?? $c['name']));
                $w = (float) str_replace(',', '.', (string) ($weightsIn[$cid] ?? $c['weight']));
                $db->update('criteria', [
                    'name'   => $n !== '' ? mb_substr($n, 0, 40) : $c['name'],
                    'weight' => $w > 0 && $w <= 100 ? $w : 1,
                ], 'id = :id', ['id' => $cid]);
            }
            if ($newName !== '' && count($existing) - count($remove) < Games::MAX_CRITERIA) {
                $w = (float) str_replace(',', '.', Request::input('crit_new_weight', '1'));
                $sort = (int) $db->value('SELECT COALESCE(MAX(sort), -1) + 1 FROM criteria WHERE game_id = ?', [$game['id']]);
                $db->insert('criteria', ['game_id' => $game['id'], 'name' => mb_substr($newName, 0, 40), 'weight' => $w > 0 && $w <= 100 ? $w : 1, 'sort' => $sort]);
            }
        });
        // Online games: the host plays too.
        $fresh = Games::find((int) $game['id']);
        if ($fresh['mode'] === 'online') {
            Games::addUser((int) $game['id'], current_user());
        }
        if (!Session::get('errors')) {
            Session::flash('success', t('game.saved'));
        }
        redirect('/g/' . $game['id'] . '/setup');
    }

    // --- Items ---------------------------------------------------------------

    public function addItem(string $id): void
    {
        [$game] = $this->owned($id);
        // Several at once: one per line.
        $lines = array_filter(array_map('trim', preg_split('/\R/', Request::input('name')) ?: []), static fn ($l) => $l !== '');
        $count = (int) \App\App::db()->value('SELECT COUNT(*) FROM items WHERE game_id = ?', [$game['id']]);
        if (!$lines) {
            back_with([t('game.err_item_name')]);
        }
        foreach ($lines as $line) {
            if ($count >= Games::MAX_ITEMS) {
                Session::flash('errors', [t('game.err_too_many', ['max' => Games::MAX_ITEMS])]);
                break;
            }
            $newId = Games::addItem($game, mb_substr($line, 0, Games::ITEM_MAX), count($lines) === 1 ? mb_substr(trim(Request::input('details')), 0, 200) : '');
            if (count($lines) === 1 && $this->hasUpload()) {
                $err = ItemPictures::save(Games::item($game, $newId), $_FILES['picture']);
                if ($err !== null) {
                    Session::flash('errors', [$err]);
                }
            }
            $game = Games::find((int) $game['id']);
            $count++;
        }
        $this->back($game, '/setup#items');
    }

    public function updateItem(string $id, string $itemId): void
    {
        [$game] = $this->owned($id);
        $item = Games::item($game, (int) $itemId);
        $name = trim(Request::input('name'));
        if ($item !== null && $name !== '') {
            \App\App::db()->update('items', [
                'name' => mb_substr($name, 0, Games::ITEM_MAX),
                'details' => mb_substr(trim(Request::input('details')), 0, 200) ?: null,
            ], 'id = :id', ['id' => $item['id']]);
            if ($this->hasUpload()) {
                $err = ItemPictures::save($item, $_FILES['picture']);
                if ($err !== null) {
                    Session::flash('errors', [$err]);
                }
            } elseif (Request::input('remove_picture') === '1') {
                ItemPictures::remove($item);
            }
            Games::touch((int) $game['id']);
        }
        $this->back($game, '/setup#items');
    }

    private function hasUpload(): bool
    {
        return isset($_FILES['picture']) && is_array($_FILES['picture'])
            && ($_FILES['picture']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
    }

    /** An item's picture. In a blind game the others only see it once the game is over. */
    public function picture(string $id, string $itemId): void
    {
        [$game, $user] = $this->load($id);
        $item = Games::item($game, (int) $itemId);
        if ($item === null || ((int) $game['blind'] === 1 && $game['status'] !== 'finished' && !Games::isOwner($game, $user))) {
            $this->notFound();
        }
        ItemPictures::send($item['picture'] ?? null);
    }

    public function deleteItem(string $id, string $itemId): void
    {
        [$game] = $this->owned($id);
        if ((int) $game['current_item_id'] === (int) $itemId) {
            \App\App::db()->run('UPDATE games SET current_item_id = NULL, show_item_result = 0 WHERE id = ?', [$game['id']]);
        }
        $item = Games::item($game, (int) $itemId);
        if ($item !== null) {
            ItemPictures::deleteFile($item['picture'] ?? null);
        }
        \App\App::db()->run('DELETE FROM items WHERE id = ? AND game_id = ?', [(int) $itemId, $game['id']]);
        Games::touch((int) $game['id']);
        $this->back($game, '/setup#items');
    }

    public function moveItem(string $id, string $itemId): void
    {
        [$game] = $this->owned($id);
        Games::move('items', $game, (int) $itemId, Request::input('dir') === 'up' ? -1 : 1);
        $this->back($game, '/setup#items');
    }

    // --- People --------------------------------------------------------------

    public function addPerson(string $id): void
    {
        [$game] = $this->owned($id);
        $lines = array_filter(array_map('trim', preg_split('/[\r\n,]+/', Request::input('name')) ?: []), static fn ($l) => $l !== '');
        if (!$lines) {
            back_with([t('game.err_person_name')]);
        }
        $db = \App\App::db();
        foreach ($lines as $name) {
            if ((int) $db->value('SELECT COUNT(*) FROM participants WHERE game_id = ?', [$game['id']]) >= Games::MAX_PEOPLE) {
                Session::flash('errors', [t('game.err_too_many_people', ['max' => Games::MAX_PEOPLE])]);
                break;
            }
            $name = mb_substr($name, 0, Games::PERSON_MAX);
            if ($db->value('SELECT 1 FROM participants WHERE game_id = ? AND name = ? COLLATE NOCASE', [$game['id'], $name])) {
                Session::flash('errors', [t('game.err_person_taken', ['name' => $name])]);
                continue;
            }
            Games::addParticipant($game, $name);
        }
        $this->back($game, '/setup#people');
    }

    public function updatePerson(string $id, string $pid): void
    {
        [$game] = $this->owned($id);
        $p = Games::participant($game, (int) $pid);
        $name = mb_substr(trim(Request::input('name')), 0, Games::PERSON_MAX);
        if ($p !== null && $name !== '') {
            \App\App::db()->update('participants', ['name' => $name], 'id = :id', ['id' => $p['id']]);
            Games::touch((int) $game['id']);
        }
        $this->back($game, '/setup#people');
    }

    public function deletePerson(string $id, string $pid): void
    {
        [$game] = $this->owned($id);
        \App\App::db()->run('DELETE FROM participants WHERE id = ? AND game_id = ?', [(int) $pid, $game['id']]);
        Games::touch((int) $game['id']);
        $this->back($game, '/setup#people');
    }

    public function movePerson(string $id, string $pid): void
    {
        [$game] = $this->owned($id);
        Games::move('participants', $game, (int) $pid, Request::input('dir') === 'up' ? -1 : 1);
        $this->back($game, '/setup#people');
    }

    public function link(string $id): void
    {
        [$game, $user] = $this->owned($id);
        Games::makeLink((int) $game['id'], (int) $user['id']);
        redirect('/g/' . $game['id'] . '/setup#people');
    }

    // --- Play ----------------------------------------------------------------

    public function start(string $id): void
    {
        [$game] = $this->owned($id);
        $gid = (int) $game['id'];
        $db = \App\App::db();
        if ((int) $db->value('SELECT COUNT(*) FROM items WHERE game_id = ?', [$gid]) === 0) {
            back_with([t('game.err_no_items')]);
        }
        if ((int) $db->value('SELECT COUNT(*) FROM participants WHERE game_id = ?', [$gid]) === 0) {
            back_with([t('game.err_no_people')]);
        }
        Games::start($game);
        redirect('/g/' . $gid);
    }

    public function next(string $id): void
    {
        [$game] = $this->owned($id);
        if ($game['status'] === 'playing') {
            Games::itemDone($game);
            $game = Games::find((int) $game['id']);
            // Nothing left in a set order: on to the finale.
            if ($game['item_order'] !== 'free' && $game['current_item_id'] === null) {
                Games::finish($game);
            }
        }
        redirect('/g/' . $game['id']);
    }

    public function pick(string $id, string $itemId): void
    {
        [$game] = $this->owned($id);
        Games::pick($game, (int) $itemId);
        redirect('/g/' . $game['id']);
    }

    public function finish(string $id): void
    {
        [$game] = $this->owned($id);
        Games::finish($game);
        redirect('/g/' . $game['id'] . '/results', ['reveal' => 1]);
    }

    public function reopen(string $id): void
    {
        [$game] = $this->owned($id);
        Games::reopen($game);
        redirect('/g/' . $game['id']);
    }

    public function toSetup(string $id): void
    {
        [$game] = $this->owned($id);
        Games::backToSetup($game);
        redirect('/g/' . $game['id'] . '/setup');
    }

    /** Which item a rating is for: the one asked for (when it is in play), else the current one. */
    private function ratingItem(array $game): ?array
    {
        $itemId = (int) (Request::method() === 'POST' ? Request::input('item') : Request::query('item'));
        if ($itemId > 0) {
            $item = Games::item($game, $itemId);
            return $item !== null && $item['play_pos'] !== null ? $item : null;
        }
        return Games::current($game);
    }

    /** @return array{0: array, 1: array, 2: array, 3: array} game, user, participant, item */
    private function rateTarget(string $id, string $pid): array
    {
        [$game, $user] = $this->load($id);
        $p = Games::participant($game, (int) $pid);
        if ($p === null) {
            $this->notFound();
        }
        $mine = Games::ratableBy($game, $user, [$p]);
        if (!$mine || $game['status'] === 'setup') {
            $this->forbidden();
        }
        $item = $this->ratingItem($game);
        if ($item === null) {
            redirect('/g/' . $game['id']);
        }
        return [$game, $user, $p, $item];
    }

    public function rateForm(string $id, string $pid): void
    {
        [$game, $user, $p, $item] = $this->rateTarget($id, $pid);
        $this->view('game/rate', [
            'title'    => $p['name'],
            'game'     => $game,
            'person'   => $p,
            'item'     => $item,
            'criteria' => Games::criteria((int) $game['id']),
            'given'    => Games::ratingsOf((int) $item['id'], (int) $p['id']),
            'back'     => Request::query('back'),
        ]);
    }

    public function rate(string $id, string $pid): void
    {
        [$game, $user, $p, $item] = $this->rateTarget($id, $pid);
        $scale = $game['scale_def'];
        $values = [];
        $in = (array) ($_POST['v'] ?? []);
        foreach (Games::criteria((int) $game['id']) as $c) {
            $raw = $in[$c['id']] ?? null;
            if ($raw === null || $raw === '') {
                continue;
            }
            $v = (float) str_replace(',', '.', (string) $raw);
            if (!Scale::isValid($scale, $v)) {
                back_with([t('rate.err_value')]);
            }
            $values[(int) $c['id']] = $v;
        }
        if (!$values) {
            back_with([t('rate.err_missing')]);
        }
        Games::rate($game, (int) $item['id'], (int) $p['id'], $values);
        $missing = count(Games::criteria((int) $game['id'])) - count(Games::ratingsOf((int) $item['id'], (int) $p['id']));
        if ($missing > 0) {
            back_with([t('rate.err_missing')]);
        }
        Session::flash('success', t('rate.saved', ['name' => $p['name']]));
        $this->afterRate($game, $item);
    }

    /**
     * The tier board: the current item plus every item this person placed before, in one go.
     * t[itemId] = tier value; an item left out keeps its old tier.
     */
    public function rateTiers(string $id, string $pid): void
    {
        [$game, $user, $p, $item] = $this->rateTarget($id, $pid);
        $scale = $game['scale_def'];
        $criteria = Games::criteria((int) $game['id']);
        if ($scale['type'] !== 'tiers' || count($criteria) !== 1) {
            $this->forbidden();
        }
        $cid = (int) $criteria[0]['id'];
        $moves = [];
        foreach ((array) ($_POST['t'] ?? []) as $itemId => $raw) {
            if ($raw === null || $raw === '') {
                continue;
            }
            $target = Games::item($game, (int) $itemId);
            if ($target === null || $target['play_pos'] === null) {
                continue;
            }
            $v = (float) str_replace(',', '.', (string) $raw);
            if (!Scale::isValid($scale, $v)) {
                back_with([t('rate.err_value')]);
            }
            $moves[(int) $target['id']] = $v;
        }
        if (!isset($moves[(int) $item['id']]) && !Games::ratingsOf((int) $item['id'], (int) $p['id'])) {
            back_with([t('rate.err_missing')]);
        }
        foreach ($moves as $itemId => $v) {
            Games::rate($game, $itemId, (int) $p['id'], [$cid => $v]);
        }
        Session::flash('success', t('rate.saved', ['name' => $p['name']]));
        $this->afterRate($game, $item);
    }

    public function pass(string $id, string $pid): void
    {
        [$game, $user, $p, $item] = $this->rateTarget($id, $pid);
        Games::pass($game, (int) $item['id'], (int) $p['id']);
        Session::flash('success', t('rate.passed', ['name' => $p['name']]));
        $this->afterRate($game, $item);
    }

    private function afterRate(array $game, array $item): never
    {
        if (Request::input('back') === 'results') {
            redirect('/g/' . $game['id'] . '/results');
        }
        redirect('/g/' . $game['id']);
    }

    // --- Results -------------------------------------------------------------

    public function results(string $id): void
    {
        [$game, $user] = $this->load($id);
        // Blind names and other people's scores stay hidden until the game is over (the host may peek).
        if ($game['status'] !== 'finished' && !Games::isOwner($game, $user)) {
            redirect('/g/' . $game['id']);
        }
        $this->view('game/results', [
            'title'   => $game['name'],
            'game'    => $game,
            'user'    => $user,
            'isOwner' => Games::isOwner($game, $user),
            'r'       => Results::compute($game),
            'reveal'  => Request::query('reveal') === '1',
            'wide'    => true,
        ]);
    }

    public function csv(string $id): void
    {
        [$game, $user] = $this->load($id);
        if ($game['status'] !== 'finished' && !Games::isOwner($game, $user)) {
            $this->forbidden();
        }
        $file = preg_replace('/[^\p{L}\p{N} _-]+/u', '', (string) $game['name']) ?: 'results';
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . str_replace('"', '', $file) . '.csv"');
        echo Results::csv($game);
        exit;
    }

    /** For whoever pours in a blind tasting: which code is which. */
    public function pour(string $id): void
    {
        [$game] = $this->owned($id);
        $this->view('game/pour', ['title' => t('pour.title'), 'game' => $game, 'items' => Games::items((int) $game['id'], true)]);
    }

    /** Same setup, fresh scores. */
    public function copy(string $id): void
    {
        [$game, $user] = $this->owned($id);
        $db = \App\App::db();
        $newId = $db->transaction(function () use ($db, $game, $user) {
            $newId = $db->insert('games', [
                'owner_id' => $user['id'], 'name' => mb_substr($game['name'] . ' (2)', 0, Games::NAME_MAX), 'description' => $game['description'],
                'template' => $game['template'], 'mode' => $game['mode'], 'item_noun' => $game['item_noun'], 'scale' => $game['scale'],
                'item_order' => $game['item_order'], 'turn_order' => $game['turn_order'], 'reveal' => $game['reveal'],
                'blind' => $game['blind'], 'result_method' => $game['result_method'],
            ]);
            foreach (Games::criteria((int) $game['id']) as $c) {
                $db->insert('criteria', ['game_id' => $newId, 'name' => $c['name'], 'weight' => $c['weight'], 'sort' => $c['sort']]);
            }
            foreach (Games::items((int) $game['id']) as $i) {
                $newItem = $db->insert('items', ['game_id' => $newId, 'name' => $i['name'], 'details' => $i['details'], 'sort' => $i['sort']]);
                if (!empty($i['picture'])) {
                    $db->run('UPDATE items SET picture = ? WHERE id = ?', [ItemPictures::copy($i['picture'], $newId, $newItem), $newItem]);
                }
            }
            foreach (Games::participants((int) $game['id']) as $p) {
                $db->insert('participants', ['game_id' => $newId, 'user_id' => $p['user_id'], 'name' => $p['name'], 'color' => $p['color'], 'sort' => $p['sort']]);
            }
            return $newId;
        });
        Session::flash('success', t('game.copied'));
        redirect('/g/' . $newId . '/setup');
    }

    public function delete(string $id): void
    {
        [$game] = $this->owned($id);
        \App\App::db()->run('DELETE FROM games WHERE id = ?', [$game['id']]);
        ItemPictures::removeGame((int) $game['id']);
        Session::flash('success', t('game.deleted', ['name' => $game['name']]));
        redirect('/');
    }

    public function leave(string $id): void
    {
        [$game, $user] = $this->load($id);
        if (!Games::isOwner($game, $user)) {
            \App\App::db()->run('UPDATE participants SET user_id = NULL WHERE game_id = ? AND user_id = ?', [$game['id'], $user['id']]);
        }
        redirect('/');
    }
}

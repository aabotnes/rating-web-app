<?php
declare(strict_types=1);

// Local development server: let it serve real files (css, js, images) directly.
if (PHP_SAPI === 'cli-server') {
    $file = __DIR__ . parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
    if ($file !== __FILE__ && is_file($file)) {
        return false;
    }
}

require dirname(__DIR__) . '/src/bootstrap.php';

use App\Auth;
use App\Controllers\AdminController;
use App\Controllers\AuthController;
use App\Controllers\GameController;
use App\Controllers\HomeController;
use App\Controllers\JoinController;
use App\Controllers\PrefsController;
use App\Controllers\PushController;
use App\Controllers\SettingsController;
use App\Csrf;
use App\I18n;
use App\Request;
use App\Router;
use App\Security;
use App\Session;
use App\View;

Security::enforceHttps();
Security::redirectOldAddress();
// Online games ask every few seconds whether anything changed: that only reads the login, so it skips the session lock.
Session::start(Request::method() === 'GET'
    && (bool) preg_match('#/g/\d+/(state|items/\d+/picture)$#', Request::path()));
I18n::init(Auth::user()['language'] ?? null);
Security::sendHeaders();

if (Request::method() === 'POST' && !Csrf::verify()) {
    http_response_code(419);
    View::error(419);
    exit;
}

$router = new Router();

$router->get('/', [HomeController::class, 'index']);

$router->get('/login', [AuthController::class, 'loginForm']);
$router->post('/login', [AuthController::class, 'login']);
$router->post('/logout', [AuthController::class, 'logout']);
$router->get('/register', [AuthController::class, 'registerForm']);
$router->post('/register', [AuthController::class, 'register']);
$router->get('/register/done', [AuthController::class, 'registered']);
$router->get('/forgot', [AuthController::class, 'forgotForm']);
$router->post('/forgot', [AuthController::class, 'forgot']);
$router->get('/reset/{token}', [AuthController::class, 'resetForm']);
$router->post('/reset/{token}', [AuthController::class, 'reset']);

$router->get('/settings', [SettingsController::class, 'show']);
$router->post('/settings/profile', [SettingsController::class, 'profile']);
$router->post('/settings/password', [SettingsController::class, 'password']);
$router->post('/settings/delete-account', [SettingsController::class, 'deleteAccount']);
$router->get('/settings/avatar', [SettingsController::class, 'avatar']);
$router->post('/prefs', [PrefsController::class, 'update']);
$router->post('/push/subscribe', [PushController::class, 'subscribe']);
$router->post('/push/unsubscribe', [PushController::class, 'unsubscribe']);
$router->post('/push/test', [PushController::class, 'test']);

$router->post('/games', [GameController::class, 'create']);
$router->get('/g/{id}', [GameController::class, 'show']);
$router->get('/g/{id}/state', [GameController::class, 'state']);
$router->get('/g/{id}/setup', [GameController::class, 'setup']);
$router->post('/g/{id}/setup', [GameController::class, 'update']);
$router->post('/g/{id}/items', [GameController::class, 'addItem']);
$router->post('/g/{id}/items/{itemId}', [GameController::class, 'updateItem']);
$router->post('/g/{id}/items/{itemId}/delete', [GameController::class, 'deleteItem']);
$router->post('/g/{id}/items/{itemId}/move', [GameController::class, 'moveItem']);
$router->get('/g/{id}/items/{itemId}/picture', [GameController::class, 'picture']);
$router->post('/g/{id}/people', [GameController::class, 'addPerson']);
$router->post('/g/{id}/people/{pid}', [GameController::class, 'updatePerson']);
$router->post('/g/{id}/people/{pid}/delete', [GameController::class, 'deletePerson']);
$router->post('/g/{id}/people/{pid}/move', [GameController::class, 'movePerson']);
$router->post('/g/{id}/link', [GameController::class, 'link']);
$router->post('/g/{id}/start', [GameController::class, 'start']);
$router->post('/g/{id}/next', [GameController::class, 'next']);
$router->post('/g/{id}/pick/{itemId}', [GameController::class, 'pick']);
$router->post('/g/{id}/finish', [GameController::class, 'finish']);
$router->post('/g/{id}/reopen', [GameController::class, 'reopen']);
$router->post('/g/{id}/to-setup', [GameController::class, 'toSetup']);
$router->get('/g/{id}/rate/{pid}', [GameController::class, 'rateForm']);
$router->post('/g/{id}/rate/{pid}', [GameController::class, 'rate']);
$router->post('/g/{id}/tiers/{pid}', [GameController::class, 'rateTiers']);
$router->post('/g/{id}/pass/{pid}', [GameController::class, 'pass']);
$router->get('/g/{id}/results', [GameController::class, 'results']);
$router->get('/g/{id}/results.csv', [GameController::class, 'csv']);
$router->get('/g/{id}/pour', [GameController::class, 'pour']);
$router->post('/g/{id}/copy', [GameController::class, 'copy']);
$router->post('/g/{id}/delete', [GameController::class, 'delete']);
$router->post('/g/{id}/leave', [GameController::class, 'leave']);

$router->get('/join/{token}', [JoinController::class, 'show']);

$router->get('/admin', [AdminController::class, 'index']);
$router->post('/admin/users/{id}/{action}', [AdminController::class, 'action']);
$router->post('/admin/purge/{status}', [AdminController::class, 'purge']);

try {
    $router->dispatch(Request::method(), Request::path());
} catch (Throwable $e) {
    error_log((string) $e);
    if (!headers_sent()) {
        http_response_code(500);
    }
    View::error(500, App\App::isLocal() ? $e->getMessage() : '');
}

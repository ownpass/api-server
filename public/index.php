<?php

declare(strict_types=1);

use Laminas\Diactoros\ServerRequestFactory;
use Laminas\HttpHandlerRunner\Emitter\SapiEmitter;
use OwnPass\Account\PdoAccountRegistrar;
use OwnPass\Account\RegisterHandler;
use OwnPass\Account\RegisterRequestValidator;
use OwnPass\Account\AccountService;
use OwnPass\Account\ChangePasswordHandler;
use OwnPass\Account\GetAccountHandler;
use OwnPass\Account\GetAccountKeysHandler;
use OwnPass\Account\GetInvitationHandler;
use OwnPass\Account\ReplaceRecoveryKeyHandler;
use OwnPass\Account\RecoveryService;
use OwnPass\Account\ResetPasswordHandler;
use OwnPass\Account\RotateKeysHandler;
use OwnPass\Account\StartRecoveryHandler;
use OwnPass\Account\UpdateAccountHandler;
use OwnPass\Auth\ActivateDeviceHandler;
use OwnPass\Auth\DeviceService;
use OwnPass\Auth\ForgetDeviceHandler;
use OwnPass\Auth\ListDevicesHandler;
use OwnPass\Auth\LoginHandler;
use OwnPass\Auth\LoginService;
use OwnPass\Auth\LogMailer;
use OwnPass\Auth\SmtpMailer;
use Symfony\Component\Mailer\Mailer as SymfonyMailer;
use Symfony\Component\Mailer\Transport;
use OwnPass\Auth\LogoutHandler;
use OwnPass\Auth\PreloginHandler;
use OwnPass\Auth\BeginTotpHandler;
use OwnPass\Auth\ConfirmTotpHandler;
use OwnPass\Auth\DisableTotpHandler;
use OwnPass\Auth\MfaService;
use OwnPass\Admin\AdminGuard;
use OwnPass\Admin\AdminService;
use OwnPass\Admin\CreateInvitationHandler;
use OwnPass\Admin\InvitationActionHandler;
use OwnPass\Admin\ListAccountsHandler;
use OwnPass\Admin\ListClientsHandler;
use OwnPass\Admin\SetAccountStatusHandler;
use OwnPass\Admin\UpdateAccountRoleHandler;
use OwnPass\Admin\UpdateClientHandler;
use OwnPass\Auth\RateLimiter;
use OwnPass\Auth\SecretBox;
use OwnPass\Directory\DirectoryService;
use OwnPass\Directory\SearchDirectoryHandler;
use OwnPass\ItemType\CreateItemTypeHandler;
use OwnPass\ItemType\DeleteItemTypeHandler;
use OwnPass\ItemType\ItemTypeService;
use OwnPass\ItemType\ListItemTypesHandler;
use OwnPass\ItemType\ReplaceItemTypeHandler;
use OwnPass\Record\CreateRecordHandler;
use OwnPass\Record\CreateShareHandler;
use OwnPass\Record\DeleteRecordHandler;
use OwnPass\Record\GetRecordHandler;
use OwnPass\Record\LeaveShareHandler;
use OwnPass\Record\ListRecordsHandler;
use OwnPass\Record\ListSharesHandler;
use OwnPass\Record\RecordService;
use OwnPass\Record\RecordStore;
use OwnPass\Record\RotateRecordHandler;
use OwnPass\Record\ShareService;
use OwnPass\Record\UpdateRecordHandler;
use OwnPass\Record\UpdateShareHandler;
use OwnPass\Auth\VerifyMfaHandler;
use OwnPass\Auth\RefreshHandler;
use OwnPass\Auth\RegisterDeviceHandler;
use OwnPass\Auth\ResendCodeHandler;
use OwnPass\Auth\SessionService;
use OwnPass\Auth\TokenAuthenticator;
use OwnPass\Http\HealthHandler;
use OwnPass\Http\Router;
use OwnPass\Http\ServerInfoHandler;
use OwnPass\Http\TrustedProxies;

require __DIR__ . '/../vendor/autoload.php';

// Failures while starting up (an unreachable database, say) also answer with problem+json.
set_exception_handler(static function (Throwable $e): void {
    error_log(sprintf('Uncaught %s: %s in %s:%d', $e::class, $e->getMessage(), $e->getFile(), $e->getLine()));
    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: application/problem+json');
    }
    echo '{"type":"about:blank","title":"Internal server error","status":500,"code":"internal_error"}';
});

$pdo = new PDO(
    (string) getenv('DATABASE_URL'),
    (string) getenv('DATABASE_USER'),
    (string) getenv('DATABASE_PASSWORD'),
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
);

$secret = (string) getenv('SERVER_SECRET');
if (strlen($secret) < 32) {
    http_response_code(500);
    error_log('SERVER_SECRET must be set to at least 32 characters.');
    exit;
}

$mailDsn = (string) getenv('MAIL_DSN');
$mailer = $mailDsn === ''
    ? new LogMailer()
    : new SmtpMailer(new SymfonyMailer(Transport::fromDsn($mailDsn)), (string) (getenv('MAIL_FROM') ?: 'OwnPass <no-reply@localhost>'));
$limiter = new RateLimiter($pdo);
$login = new LoginService($pdo, $limiter);
$sessions = new SessionService($pdo, $login);
$authenticator = new TokenAuthenticator($pdo);
$devices = new DeviceService($pdo, $mailer, $login, $limiter);
$mfa = new MfaService($pdo, $login, $limiter, box: new SecretBox($secret));
$recovery = new RecoveryService($pdo, $limiter, $mfa, $mailer);
$store = new RecordStore($pdo);
$records = new RecordService($pdo, $store);
$shares = new ShareService($pdo, $store);
$admin = new AdminGuard($authenticator, $pdo);
$administration = new AdminService($pdo, $mailer, (string) (getenv('PUBLIC_URL') ?: 'http://localhost:8080'));
$itemTypes = new ItemTypeService($pdo);
$accounts = new AccountService($pdo, $login, $limiter);

$router = new Router();
$router->add('GET', '/v1/health', new HealthHandler());
$router->add('GET', '/v1/server', new ServerInfoHandler($pdo));
$router->add('POST', '/v1/auth/register', new RegisterHandler(new RegisterRequestValidator(), new PdoAccountRegistrar($pdo), $limiter));
$router->add('GET', '/v1/auth/prelogin', new PreloginHandler($pdo, $limiter, $secret));
$router->add('POST', '/v1/auth/login', new LoginHandler($login));
$router->add('POST', '/v1/auth/mfa', new VerifyMfaHandler($authenticator, $mfa));
$router->add('POST', '/v1/auth/refresh', new RefreshHandler($sessions, $limiter));
$router->add('POST', '/v1/auth/logout', new LogoutHandler($authenticator, $sessions));
$router->add('GET', '/v1/auth/invitation', new GetInvitationHandler($accounts));
$router->add('POST', '/v1/auth/recovery', new StartRecoveryHandler($recovery));
$router->add('POST', '/v1/auth/recovery/reset', new ResetPasswordHandler($recovery));
$router->add('GET', '/v1/account', new GetAccountHandler($authenticator, $accounts));
$router->add('PATCH', '/v1/account', new UpdateAccountHandler($authenticator, $accounts));
$router->add('GET', '/v1/account/keys', new GetAccountKeysHandler($authenticator, $accounts));
$router->add('PUT', '/v1/account/password', new ChangePasswordHandler($authenticator, $accounts));
$router->add('PUT', '/v1/account/recovery-key', new ReplaceRecoveryKeyHandler($authenticator, $accounts));
$router->add('POST', '/v1/account/rotate-keys', new RotateKeysHandler($authenticator, $accounts));
$router->add('POST', '/v1/account/mfa/totp', new BeginTotpHandler($authenticator, $mfa));
$router->add('PUT', '/v1/account/mfa/totp', new ConfirmTotpHandler($authenticator, $mfa));
$router->add('DELETE', '/v1/account/mfa/totp', new DisableTotpHandler($authenticator, $mfa));
$router->add('GET', '/v1/devices', new ListDevicesHandler($authenticator, $devices));
$router->add('DELETE', '/v1/devices/{deviceId}', new ForgetDeviceHandler($authenticator, $devices));
$router->add('POST', '/v1/devices', new RegisterDeviceHandler($authenticator, $devices));
$router->add('POST', '/v1/devices/{deviceId}/activate', new ActivateDeviceHandler($authenticator, $devices));
$router->add('POST', '/v1/devices/{deviceId}/code', new ResendCodeHandler($authenticator, $devices));
$router->add('GET', '/v1/directory', new SearchDirectoryHandler($authenticator, new DirectoryService($pdo)));
$router->add('GET', '/v1/records', new ListRecordsHandler($authenticator, $records));
$router->add('POST', '/v1/records', new CreateRecordHandler($authenticator, $records));
$router->add('GET', '/v1/records/{recordId}', new GetRecordHandler($authenticator, $records));
$router->add('PUT', '/v1/records/{recordId}', new UpdateRecordHandler($authenticator, $records));
$router->add('DELETE', '/v1/records/{recordId}', new DeleteRecordHandler($authenticator, $records));
$router->add('GET', '/v1/records/{recordId}/shares', new ListSharesHandler($authenticator, $shares));
$router->add('POST', '/v1/records/{recordId}/shares', new CreateShareHandler($authenticator, $shares));
$router->add('PATCH', '/v1/records/{recordId}/shares/{accountId}', new UpdateShareHandler($authenticator, $shares));
$router->add('DELETE', '/v1/records/{recordId}/shares/{accountId}', new LeaveShareHandler($authenticator, $shares));
$router->add('POST', '/v1/records/{recordId}/rotate', new RotateRecordHandler($authenticator, $shares));
$router->add('GET', '/v1/item-types', new ListItemTypesHandler($authenticator, $itemTypes));
$router->add('POST', '/v1/item-types', new CreateItemTypeHandler($admin, $itemTypes));
$router->add('PUT', '/v1/item-types/{typeId}', new ReplaceItemTypeHandler($admin, $itemTypes));
$router->add('DELETE', '/v1/item-types/{typeId}', new DeleteItemTypeHandler($admin, $itemTypes));
$router->add('GET', '/v1/accounts', new ListAccountsHandler($admin, $administration));
$router->add('PATCH', '/v1/accounts/{accountId}', new UpdateAccountRoleHandler($admin, $administration));
$router->add('POST', '/v1/accounts/{accountId}/deactivate', SetAccountStatusHandler::deactivate($admin, $administration));
$router->add('POST', '/v1/accounts/{accountId}/activate', SetAccountStatusHandler::activate($admin, $administration));
$router->add('POST', '/v1/invitations', new CreateInvitationHandler($admin, $administration));
$router->add('DELETE', '/v1/invitations/{invitationId}', InvitationActionHandler::cancel($admin, $administration));
$router->add('POST', '/v1/invitations/{invitationId}/resend', InvitationActionHandler::resend($admin, $administration));
$router->add('GET', '/v1/clients', new ListClientsHandler($admin, $administration));
$router->add('PATCH', '/v1/clients/{clientId}', new UpdateClientHandler($admin, $administration));

// Behind a reverse proxy the peer is the proxy. TRUSTED_PROXIES lists its addresses (comma separated, CIDR allowed), and
// only then is X-Forwarded-For believed. Every rate limit and device record reads REMOTE_ADDR, so it is set here once.
$server = $_SERVER;
try {
    $server['REMOTE_ADDR'] = TrustedProxies::fromList((string) getenv('TRUSTED_PROXIES'))->clientAddress($server);
} catch (InvalidArgumentException $e) {
    http_response_code(500);
    error_log('TRUSTED_PROXIES: ' . $e->getMessage());
    exit;
}

(new SapiEmitter())->emit($router->handle(ServerRequestFactory::fromGlobals($server)));

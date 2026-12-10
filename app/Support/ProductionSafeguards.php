<?php

namespace App\Support;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Events\ConnectionEstablished;
use Illuminate\Support\Facades\Event;
use Pdo\Mysql;
use RuntimeException;

/**
 * The KEENEY platform owns the session and database settings (SESSION_*, MYSQL_ATTR_SSL_CA). In
 * production the portal still refuses anything weaker than the platform promises, so a missing or
 * mistyped setting cannot quietly open a gap (HIPAA 164.312(a)(2)(iii), 164.312(e)(1)):
 *
 * - the session cookie is secure and encrypted, and idle time is at most
 *   portal.security.session_max_minutes;
 * - MySQL is reached over TLS with a verified certificate, or the connection is refused.
 *
 * Nothing changes outside production: a local database without TLS keeps working.
 */
class ProductionSafeguards
{
    public const DATABASE_MESSAGE = 'The database connection is not encrypted: MYSQL_ATTR_SSL_CA is not set. The portal does not connect without TLS in production.';

    public static function apply(Application $app): void
    {
        if (! $app->isProduction()) {
            return;
        }

        config([
            'session.secure' => true,
            'session.encrypt' => true,
            'session.lifetime' => min((int) config('session.lifetime'), (int) config('portal.security.session_max_minutes')),
        ]);

        Event::listen(ConnectionEstablished::class, function (ConnectionEstablished $event) {
            if ($event->connection->getDriverName() === 'mysql' && ! self::usesVerifiedTls((array) $event->connection->getConfig('options'))) {
                throw new RuntimeException(self::DATABASE_MESSAGE);
            }
        });
    }

    /**
     * @param  array<int, mixed>  $options  the connection's PDO options (config/database.php)
     */
    public static function usesVerifiedTls(array $options): bool
    {
        if (! extension_loaded('pdo_mysql')) {
            return false;
        }

        return filled($options[Mysql::ATTR_SSL_CA] ?? null) && ($options[Mysql::ATTR_SSL_VERIFY_SERVER_CERT] ?? false) === true;
    }
}

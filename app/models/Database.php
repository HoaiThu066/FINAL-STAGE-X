<?php
namespace App\Models;

use PDO;
use PDOException;

/**
 * Simple database wrapper using PDO.  All models extend this class to
 * obtain a PDO instance configured for our MySQL database.  The
 * configuration constants are defined in `config/config.php`.
 */
class Database
{
    /** @var PDO|null */
    private static $pdo = null;

    /**
     * Return a shared PDO instance.  If the connection has not yet been
     * established then a new one is created using the credentials from
     * the global config.
     *
     * @return PDO
     */
    protected static function getConnection(): PDO
    {
        if (self::$pdo !== null) {
            return self::$pdo;
        }
        $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4';
        $options = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ];
        try {
            self::$pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
        } catch (PDOException $e) {
            die('Database connection failed: ' . $e->getMessage());
        }
        return self::$pdo;
    }

    /**
     * Public static method to retrieve the shared PDO connection.  This can
     * be used by controllers when they do not have a model instance
     * available.  It internally calls the protected getConnection()
     * method to ensure the connection is instantiated only once.
     *
     * @return PDO
     */
    public static function connect(): PDO
    {
        return self::getConnection();
    }
}
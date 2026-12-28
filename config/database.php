<?php

declare(strict_types=1);

class Database
{
    private const HOST    = 'localhost';
    private const DBNAME  = 'cityfix';
    private const USER    = 'root';
    private const PASS    = '';
    private const CHARSET = 'utf8mb4';

    private static ?PDO $pdo = null;

    public static function getConnexion(): PDO
    {
        if (!isset(self::$pdo)) {
            $dbName = self::DBNAME;
            $envDb = getenv('CITYFIX_TEST_DB');
            if (defined('APP_ENV') && APP_ENV === 'local' && is_string($envDb) && preg_match('/^[a-zA-Z0-9_]+$/', $envDb) === 1) {
                $dbName = $envDb;
            }
            try {
                self::$pdo = new PDO(
                    'mysql:host=' . self::HOST . ';dbname=' . $dbName . ';charset=' . self::CHARSET,
                    self::USER,
                    self::PASS,
                    [
                        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION, // une erreur SQL lève une exception
                        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                        PDO::ATTR_EMULATE_PREPARES   => false,                  // requêtes préparées natives (anti-injection SQL)
                    ]
                );
            } catch (PDOException $e) {
                // On n'affiche jamais le détail technique à l'utilisateur.
                error_log('CITYFIX — connexion BDD impossible : ' . $e->getMessage());
                http_response_code(500);
                die('Erreur : impossible de se connecter à la base de données. Vérifiez que MySQL est démarré et que la base « cityfix » est importée.');
            }
        }
        return self::$pdo;
    }
}

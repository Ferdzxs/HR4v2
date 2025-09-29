<?php
// Utility: Reset user password hashes and clear login attempts
// Default behavior: set ALL users' passwords to Password123!
// Optional query params (for browser) or argv flags (for CLI):
//   user=<username>   Reset only this user
//   password=<plain>  Use custom password
// Examples:
//   Browser: http://localhost/HR4_COMPEN&INTELLI/password.php?user=msantos&password=MyPass!
//   CLI:     php password.php --user=msantos --password=MyPass!

require_once __DIR__ . '/config/database.php';

function getCliOptions(): array
{
    $options = ['user' => null, 'password' => null];
    if (php_sapi_name() === 'cli' && isset($GLOBALS['argv'])) {
        foreach ($GLOBALS['argv'] as $arg) {
            if (str_starts_with($arg, '--user=')) {
                $options['user'] = substr($arg, 7);
            } elseif (str_starts_with($arg, '--password=')) {
                $options['password'] = substr($arg, 11);
            }
        }
    }
    return $options;
}

function getRequestOptions(): array
{
    return [
        'user' => $_GET['user'] ?? null,
        'password' => $_GET['password'] ?? null,
    ];
}

function isPdo($conn): bool
{
    return $conn instanceof PDO;
}

function out($message)
{
    if (php_sapi_name() === 'cli') {
        fwrite(STDOUT, $message . PHP_EOL);
    } else {
        echo htmlspecialchars($message) . "<br>\n";
    }
}

try {
    $db = new Database();
    $conn = $db->getConnection();
    if (!$conn) {
        out('Error: Could not obtain database connection.');
        exit(1);
    }

    $opts = php_sapi_name() === 'cli' ? getCliOptions() : getRequestOptions();
    $targetUser = $opts['user'] ?: null;
    $newPassword = $opts['password'] ?: 'Password123!';
    $hash = password_hash($newPassword, PASSWORD_BCRYPT);

    if (isPdo($conn)) {
        if ($targetUser) {
            $stmt = $conn->prepare('UPDATE users SET password_hash = ? WHERE username = ?');
            $stmt->execute([$hash, $targetUser]);

            // Clear login attempts for this user
            $conn->prepare('DELETE FROM login_attempts WHERE username = ?')->execute([$targetUser]);
        } else {
            $stmt = $conn->prepare('UPDATE users SET password_hash = ?');
            $stmt->execute([$hash]);

            // Clear all login attempts
            $conn->exec('DELETE FROM login_attempts');
        }
    } else {
        // MySQLi path
        if ($targetUser) {
            $stmt = $conn->prepare('UPDATE users SET password_hash = ? WHERE username = ?');
            $stmt->bind_param('ss', $hash, $targetUser);
            $stmt->execute();
            $stmt->close();

            $stmt2 = $conn->prepare('DELETE FROM login_attempts WHERE username = ?');
            $stmt2->bind_param('s', $targetUser);
            $stmt2->execute();
            $stmt2->close();
        } else {
            $stmt = $conn->prepare('UPDATE users SET password_hash = ?');
            $stmt->bind_param('s', $hash);
            $stmt->execute();
            $stmt->close();

            $conn->query('DELETE FROM login_attempts');
        }
    }

    if ($targetUser) {
        out("Success: Updated password for user '{$targetUser}'.");
    } else {
        out('Success: Updated password for ALL users.');
    }
    out("New password: {$newPassword}");
    out('You can now log in.');
} catch (Throwable $e) {
    out('Exception: ' . $e->getMessage());
    exit(1);
}



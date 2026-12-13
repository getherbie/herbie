<?php

declare(strict_types=1);

namespace herbie\plugins\admin\users;

use Closure;
use herbie\Alias;
use herbie\plugins\admin\data\DataSchemaService;
use PHPMailer\PHPMailer\PHPMailer;
use Throwable;

use function array_filter;
use function bin2hex;
use function file_put_contents;
use function filter_var;
use function flock;
use function fopen;
use function ftruncate;
use function fwrite;
use function hash;
use function hash_equals;
use function is_array;
use function is_dir;
use function json_decode;
use function json_encode;
use function mkdir;
use function preg_match;
use function random_bytes;
use function rewind;
use function stream_get_contents;
use function strtolower;
use function time;
use function trim;

/**
 * Email-based password reset: throttled token requests, hashed token
 * storage with expiry, and single use. State lives in one JSON file
 * under site/runtime/admin-password-reset/, written under a bounded
 * lock like the login throttle in Session.
 */
final class PasswordResetService
{
    /** @var Closure(string, array<string, string>): string */
    private readonly Closure $translate;

    /** @var Closure(string, string, string): bool */
    private readonly Closure $sendMail;

    /**
     * @param array<string, mixed> $mail Mail settings (from/fromName/file/smtp) from plugins.admin.mail
     * @param null|Closure(string, array<string, string>): string $translate
     * @param null|Closure(string, string, string): bool $mailer Recipient, subject and plain-text body
     */
    public function __construct(
        private readonly Alias $alias,
        private readonly DataSchemaService $dataSchema,
        private readonly array $mail = [],
        private readonly int $ttlSeconds = 3600,
        private readonly int $maxRequests = 5,
        private readonly int $windowSeconds = 3600,
        ?Closure $translate = null,
        ?Closure $mailer = null,
    ) {
        $this->translate = $translate ?? static fn(string $key, array $params = []): string => $key;
        $this->sendMail = $mailer ?? fn(string $to, string $subject, string $body): bool => $this->sendMailDefault($to, $subject, $body);
    }

    /**
     * Requests a reset mail for a user name or email address. Always
     * returns quietly: unknown identifiers, accounts without an email
     * address and throttled requests send nothing, so the caller can
     * show the same message in every case.
     */
    public function request(string $identifier, string $ip, string $resetUrl): void
    {
        $identifier = trim($identifier);
        if ($identifier === '') {
            return;
        }
        $now = time();
        $throttleKey = hash('sha256', strtolower($identifier) . '|' . $ip);
        $allowed = false;
        $this->update(function (array &$state) use ($throttleKey, $now, &$allowed): bool {
            $attempt = $state['attempts'][$throttleKey] ?? null;
            if (!is_array($attempt) || $now - (int)($attempt['windowStart'] ?? 0) >= $this->windowSeconds) {
                $state['attempts'][$throttleKey] = ['count' => 1, 'windowStart' => $now];
                $allowed = true;
                return true;
            }
            if ((int)($attempt['count'] ?? 0) >= $this->maxRequests) {
                return false;
            }
            $state['attempts'][$throttleKey]['count'] = (int)$attempt['count'] + 1;
            $allowed = true;
            return true;
        });
        if (!$allowed) {
            return;
        }

        $users = $this->dataSchema->users();
        $username = $this->findUsername($users, $identifier);
        if ($username === null) {
            return;
        }
        $email = (string)($users[$username]['email'] ?? '');
        if ($email === '' || ($users[$username]['readOnly'] ?? false)) {
            return;
        }

        $token = bin2hex(random_bytes(32));
        $this->update(function (array &$state) use ($username, $token, $now): bool {
            $state['tokens'][$username] = [
                'hash' => hash('sha256', $token),
                'expires' => $now + $this->ttlSeconds,
            ];
            return true;
        });

        $translate = $this->translate;
        $body = str_replace('\\n', "\n", $translate('passwordResetMailBody', [
            'username' => $username,
            'url' => $resetUrl . '?token=' . $token,
            'minutes' => (string)max(1, intdiv($this->ttlSeconds, 60)),
        ]));
        ($this->sendMail)($email, $translate('passwordResetMailSubject', []), $body);
    }

    public function tokenIsValid(string $token): bool
    {
        return $this->matchUsername($token) !== null;
    }

    /**
     * Consumes a reset token and stores the new password. Returns the
     * user name on success, null for unknown or expired tokens.
     */
    public function consume(string $token, string $newPassword): ?string
    {
        if ($newPassword === '') {
            return null;
        }
        // Atomically match and remove the token under the state lock, so
        // two concurrent requests with the same token cannot both pass
        // validation: only the claim winner may change the password.
        $claimed = $this->findToken($token, true);
        if ($claimed === null) {
            return null;
        }
        $username = $claimed['username'];
        if (($this->dataSchema->users()[$username]['readOnly'] ?? false)) {
            // The claimed token stays consumed: it must not become
            // usable again if the account is unlocked later.
            return null;
        }
        try {
            $this->dataSchema->savePasswordHash($username, password_hash($newPassword, PASSWORD_DEFAULT));
        } catch (Throwable $e) {
            // The token was already claimed above; restore it (unless a
            // newer token replaced it meanwhile) so the user can retry
            // the same link once writing works again.
            $this->update(function (array &$state) use ($claimed, $token, $username): bool {
                if (isset($state['tokens'][$username])) {
                    return false;
                }
                $state['tokens'][$username] = [
                    'hash' => hash('sha256', $token),
                    'expires' => $claimed['expires'],
                ];
                return true;
            });
            throw $e;
        }
        return $username;
    }

    private function matchUsername(string $token): ?string
    {
        return $this->findToken($token, false)['username'] ?? null;
    }

    /**
     * Finds the token owner under the state lock, pruning expired tokens.
     * With $consume the matched token is removed in the same locked
     * update, making consumption atomic against concurrent requests.
     *
     * @return array{username: string, expires: int}|null
     */
    private function findToken(string $token, bool $consume): ?array
    {
        if (preg_match('/^[a-f0-9]{64}$/', $token) !== 1) {
            return null;
        }
        $now = time();
        $tokenHash = hash('sha256', $token);
        $found = null;
        $this->update(function (array &$state) use ($consume, $now, $tokenHash, &$found): bool {
            $changed = false;
            foreach ($state['tokens'] as $username => $entry) {
                if (!is_array($entry) || (int)($entry['expires'] ?? 0) <= $now) {
                    unset($state['tokens'][$username]);
                    $changed = true;
                    continue;
                }
                if (is_string($entry['hash'] ?? null) && hash_equals($entry['hash'], $tokenHash)) {
                    $found = ['username' => (string)$username, 'expires' => (int)$entry['expires']];
                    if ($consume) {
                        unset($state['tokens'][$username]);
                        $changed = true;
                    }
                    break;
                }
            }
            return $changed;
        });
        return $found;
    }

    /**
     * @param array<string, array{email: string}> $users
     */
    private function findUsername(array $users, string $identifier): ?string
    {
        if (isset($users[$identifier])) {
            return $identifier;
        }
        foreach ($users as $username => $user) {
            if (strcasecmp((string)($user['email'] ?? ''), $identifier) === 0 && ($user['email'] ?? '') !== '') {
                return (string)$username;
            }
        }
        return null;
    }

    private function sendMailDefault(string $to, string $subject, string $body): bool
    {
        $from = trim((string)($this->mail['from'] ?? ''));
        if (filter_var($from, FILTER_VALIDATE_EMAIL) === false) {
            // Placeholder only; production sites configure a real sender.
            $from = 'no-reply@example.com';
        }
        try {
            $mail = new PHPMailer(true);
            $mail->CharSet = PHPMailer::CHARSET_UTF8;
            $mail->setFrom($from, trim((string)($this->mail['fromName'] ?? '')));
            $mail->addAddress($to);
            $mail->Subject = $subject;
            $mail->isHTML(false);
            $mail->Body = $body;

            $file = trim((string)($this->mail['file'] ?? ''));
            if ($file !== '' && str_starts_with($file, '@')) {
                $file = $this->alias->get($file);
            }
            if ($file !== '') {
                $mail->preSend();
                return file_put_contents($file, $mail->getSentMIMEMessage()) !== false;
            }

            $smtp = is_array($this->mail['smtp'] ?? null) ? $this->mail['smtp'] : [];
            $mail->isSMTP();
            $mail->Host = (string)($smtp['host'] ?? 'localhost');
            $mail->Port = (int)($smtp['port'] ?? 587);
            $mail->SMTPAuth = (bool)($smtp['auth'] ?? false);
            $mail->Username = (string)($smtp['username'] ?? '');
            $mail->Password = (string)($smtp['password'] ?? '');
            $mail->SMTPSecure = (string)($smtp['encryption'] ?? 'tls');
            return $mail->send();
        } catch (Throwable $e) {
            error_log('Password reset mail failed: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Runs $mutator against the decoded reset state under a bounded file
     * lock and writes it back when the mutator returns true.
     *
     * @param callable(array{tokens: array<string, mixed>, attempts: array<string, mixed>}): bool $mutator
     */
    private function update(callable $mutator): void
    {
        $dir = $this->alias->get('@site/runtime/admin-password-reset');
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $handle = @fopen($dir . '/tokens.json', 'c+');
        if ($handle === false) {
            return;
        }

        $locked = false;
        try {
            // Bounded lock acquisition, like the login throttle: never
            // block a request forever on a contended state file.
            for ($attempt = 0; $attempt < 50 && !$locked; $attempt++) {
                $locked = @flock($handle, LOCK_EX | LOCK_NB);
                if (!$locked) {
                    usleep(20_000);
                }
            }

            rewind($handle);
            $state = json_decode((string)stream_get_contents($handle), true);
            $state = is_array($state) ? $state : [];
            $state['tokens'] = is_array($state['tokens'] ?? null) ? $state['tokens'] : [];
            $state['attempts'] = is_array($state['attempts'] ?? null) ? $state['attempts'] : [];
            if (!$mutator($state)) {
                return;
            }
            // Drop expired/empty sections so the file stays small.
            $state['tokens'] = array_filter($state['tokens'], 'is_array');
            $state['attempts'] = array_filter($state['attempts'], 'is_array');

            rewind($handle);
            ftruncate($handle, 0);
            fwrite($handle, (string)json_encode($state));
            fflush($handle);
        } finally {
            if ($locked) {
                flock($handle, LOCK_UN);
            }
            fclose($handle);
        }
    }
}

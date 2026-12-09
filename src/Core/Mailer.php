<?php

declare(strict_types=1);

namespace ThreadHub\Core;

use ThreadHub\AppException;
use ThreadHub\Config;

/**
 * Outbound mailer supporting Mailpit, authenticated SMTP, and private loopback capture.
 * Never enables SMTPDebug and never exposes raw reset tokens, SMTP passwords, or email bodies in exceptions/app.log.
 */
final class Mailer
{
    public function __construct(private readonly Config $config)
    {
    }

    public function send(
        string $toEmail,
        string $subject,
        string $textBody,
        ?string $htmlBody = null,
        ?string $toName = null
    ): void {
        $driver = strtolower(trim((string) $this->config->get('mail.driver', 'mailpit')));
        $fromAddress = trim((string) $this->config->get('mail.from_address', 'no-reply@threadhub.local'));
        $fromName = trim((string) $this->config->get('mail.from_name', 'ThreadHub'));

        if ($driver === 'log') {
            $this->writeLocalLog($toEmail, $toName, $fromAddress, $fromName, $subject, $textBody);
            throw new AppException('The diagnostic log does not deliver email.', 500);
        }

        if ($driver === 'capture') {
            $this->captureLocally($toEmail, $subject, $textBody);
            return;
        }

        if (!in_array($driver, ['mailpit', 'smtp'], true)) {
            throw new AppException('Unsupported mail driver configuration.', 500);
        }

        $this->ensurePhpMailerLoaded();

        /** @var class-string<\PHPMailer\PHPMailer\PHPMailer> $phpMailerClass */
        $phpMailerClass = 'PHPMailer\\PHPMailer\\PHPMailer';

        try {
            $mail = new $phpMailerClass(true);
            $mail->isSMTP();
            $mail->SMTPDebug = 0;
            $mail->CharSet = 'UTF-8';
            $mail->Timeout = 10;
            $mail->Host = (string) $this->config->get('mail.host', '127.0.0.1');
            $mail->Port = (int) $this->config->get('mail.port', 1025);

            if ($driver === 'mailpit') {
                $mail->SMTPAuth = false;
                $mail->SMTPSecure = '';
                $mail->SMTPAutoTLS = false;
            } else {
                $username = (string) $this->config->get('mail.username', '');
                $password = (string) $this->config->get('mail.password', '');
                $encryption = strtolower(trim((string) $this->config->get('mail.encryption', '')));
                if (!in_array($encryption, ['tls', 'starttls', 'ssl', 'smtps'], true)) {
                    throw new AppException('SMTP requires TLS encryption.', 500);
                }

                $mail->SMTPAuth = $username !== '';
                if ($mail->SMTPAuth) {
                    $mail->Username = $username;
                    $mail->Password = $password;
                }
                if ($encryption === 'tls' || $encryption === 'starttls') {
                    $mail->SMTPSecure = $phpMailerClass::ENCRYPTION_STARTTLS;
                } elseif ($encryption === 'ssl' || $encryption === 'smtps') {
                    $mail->SMTPSecure = $phpMailerClass::ENCRYPTION_SMTPS;
                }
            }

            $mail->setFrom($fromAddress, $fromName);
            $mail->addAddress($toEmail, $toName ?? '');
            $mail->Subject = $this->sanitizeHeader($subject);

            if ($htmlBody !== null && $htmlBody !== '') {
                $mail->isHTML(true);
                $mail->Body = $htmlBody;
                $mail->AltBody = $textBody;
            } else {
                $mail->isHTML(false);
                $mail->Body = $textBody;
            }

            $mail->send();
        } catch (\Throwable) {
            // Intentionally do not chain PHPMailer exception messages so SMTP credentials,
            // email bodies, or reset tokens can never reach app.log via bootstrap exception logging.
            throw new AppException('Unable to deliver email at this time.', 500);
        }
    }

    private function captureLocally(string $toEmail, string $subject, string $textBody): void
    {
        $env = strtolower(trim((string) $this->config->get('app.env')));
        $client = $_SERVER['REMOTE_ADDR'] ?? '';
        if ($env !== 'local' || !in_array($client, ['127.0.0.1', '::1', '::ffff:127.0.0.1'], true)) {
            throw new AppException('Local mail capture requires a loopback request in the local environment.', 500);
        }

        // This fixed directory is outside the web root and Apache denies direct access to storage.
        $directory = dirname(__DIR__, 2) . '/storage/logs';
        if (!is_dir($directory) && !@mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new AppException('Unable to initialize the local mail capture directory.', 500);
        }
        $path = $directory . '/mail-capture.txt';
        $entry = sprintf("[%s UTC] To: %s | Subject: %s\n%s\n\n", gmdate('Y-m-d H:i:s'),
            $this->sanitizeHeader($toEmail), $this->sanitizeHeader($subject), $textBody);
        if (@file_put_contents($path, $entry, FILE_APPEND | LOCK_EX) !== strlen($entry)) {
            throw new AppException('Unable to write the local mail capture.', 500);
        }
        @chmod($path, 0600);
    }

    private function writeLocalLog(
        string $toEmail,
        ?string $toName,
        string $fromAddress,
        string $fromName,
        string $subject,
        string $textBody
    ): void {
        $env = strtolower(trim((string) $this->config->get('app.env', 'local')));
        if (!in_array($env, ['local', 'demo'], true)) {
            throw new AppException('The log mail driver is permitted only in local or demo environments.', 500);
        }

        $logPath = (string) $this->config->get('mail.log_path', dirname(__DIR__, 2) . '/storage/logs/mail.log');
        $logDir = dirname($logPath);
        if (!is_dir($logDir) && !@mkdir($logDir, 0700, true) && !is_dir($logDir)) {
            throw new AppException('Failed to initialize local mail log directory.', 500);
        }

        $safeSubject = $this->sanitizeHeader($subject);
        $safeTo = $this->sanitizeHeader($toEmail);
        $safeFrom = $this->sanitizeHeader($fromAddress);
        $recipientLine = ($toName !== null && $toName !== '')
            ? sprintf('%s <%s>', $this->sanitizeHeader($toName), $safeTo)
            : $safeTo;

        $entry = sprintf(
            "[%s UTC] From: %s <%s> | To: %s | Subject: %s\n%s\n%s\n",
            gmdate('Y-m-d H:i:s'),
            $this->sanitizeHeader($fromName),
            $safeFrom,
            $recipientLine,
            $safeSubject,
            preg_replace('/([#?]token=)[a-f0-9]{64}\b/i', '$1[redacted]', $textBody),
            str_repeat('-', 72)
        );

        $written = @file_put_contents($logPath, $entry, FILE_APPEND | LOCK_EX);
        if ($written === false) {
            throw new AppException('Failed to write email to local mail log.', 500);
        }
        @chmod($logPath, 0600);
    }

    private function ensurePhpMailerLoaded(): void
    {
        if (class_exists('PHPMailer\\PHPMailer\\PHPMailer')) {
            return;
        }

        $autoloadPath = dirname(__DIR__, 2) . '/vendor/autoload.php';
        if (is_file($autoloadPath)) {
            require_once $autoloadPath;
        }

        if (!class_exists('PHPMailer\\PHPMailer\\PHPMailer')) {
            throw new AppException(
                'PHPMailer dependency is not installed. Run "composer install" or use MAIL_DRIVER=capture for local testing.',
                500
            );
        }
    }

    private function sanitizeHeader(string $value): string
    {
        return trim((string) preg_replace('/[\r\n\0]+/', ' ', $value));
    }
}

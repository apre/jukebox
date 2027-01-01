<?php

namespace Jukebox\Tests\Support;

use RuntimeException;

/** Serveur PHP local branché sur la base de test, partagé par toute la suite. */
final class Server
{
    private static ?self $instance = null;

    public readonly string $url;
    private readonly string $logFile;
    private readonly string $mailFile;
    /** @var resource */
    private $process;

    public static function instance(): self
    {
        return self::$instance ??= new self();
    }

    /** Variables qui branchent un processus PHP sur la base de test. */
    public static function environment(): array
    {
        return [
            // Vide par défaut : ni le config.php du développeur ni ses secrets ne sont lus.
            'JUKEBOX_CONFIG' => self::configFile(),
            'DB_DRIVER' => getenv('TEST_DB_DRIVER'),
            'DB_PATH' => (string) getenv('TEST_DB_PATH'),
            'AUDIO_PATH' => self::audioDirectory(),
            'DB_HOST' => getenv('TEST_DB_HOST'),
            'DB_PORT' => getenv('TEST_DB_PORT'),
            'DB_NAME' => getenv('TEST_DB_NAME'),
            'DB_USER' => getenv('TEST_DB_USER'),
            'DB_PASS' => getenv('TEST_DB_PASS'),
            'YOUTUBE_API_KEY' => 'fausse-cle',
        ];
    }

    /** Dossier jetable : jamais les fichiers audio du développeur. */
    private static function audioDirectory(): string
    {
        static $path = null;
        if ($path === null) {
            $path = sys_get_temp_dir() . '/jukebox-audio-' . bin2hex(random_bytes(6));
            register_shutdown_function(static function () use ($path): void {
                array_map('unlink', glob($path . '/*') ?: []);
                @rmdir($path);
            });
        }
        return $path;
    }

    private static function configFile(): string
    {
        static $path = null;
        if ($path === null) {
            $path = tempnam(sys_get_temp_dir(), 'jukebox-config-');
            register_shutdown_function(static function () use ($path): void {
                @unlink($path);
            });
            file_put_contents($path, '<?php return [];');
        }
        return $path;
    }

    /** Remplace le config.php lu par le serveur et par bin/admin. */
    public static function configure(array $values): void
    {
        file_put_contents(self::configFile(), '<?php return ' . var_export($values, true) . ';');
    }

    private function __construct()
    {
        $root = dirname(__DIR__, 2);
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        $address = stream_socket_get_name($socket, false);
        fclose($socket);

        $this->url = 'http://' . $address;
        $this->logFile = tempnam(sys_get_temp_dir(), 'jukebox-test-');
        $this->mailFile = $this->logFile . '.mail';
        $process = proc_open(
            [
                PHP_BINARY,
                '-d', 'auto_prepend_file=' . __DIR__ . '/fake_youtube.php',
                '-d', 'error_reporting=-1',
                // Sinon configure() ne prend effet qu’après opcache.revalidate_freq (2 s).
                '-d', 'opcache.enable=0',
                '-d', 'sendmail_path="/bin/sh ' . __DIR__ . '/sendmail.sh"',
                '-d', 'post_max_size=60M',
                '-d', 'log_errors=1',
                '-d', 'error_log=',
                '-S', $address, '-t', $root, $root . '/bin/router.php',
            ],
            [['file', '/dev/null', 'r'], ['file', $this->logFile, 'a'], ['file', $this->logFile, 'a']],
            $pipes,
            $root,
            self::environment() + ['JUKEBOX_TEST_MAIL' => $this->mailFile]
        );
        if ($process === false) {
            throw new RuntimeException('Le serveur de test ne démarre pas.');
        }
        $this->process = $process;
        register_shutdown_function([$this, 'stop']);

        for ($i = 0; $i < 100; $i++) {
            $connection = @stream_socket_client('tcp://' . $address, $code, $message, 0.1);
            if ($connection) {
                fclose($connection);
                return;
            }
            usleep(50000);
        }
        throw new RuntimeException('Le serveur de test ne répond pas : ' . $this->log());
    }

    public function log(int $offset = 0): string
    {
        return (string) file_get_contents($this->logFile, false, null, $offset);
    }

    public function logSize(): int
    {
        clearstatcache(true, $this->logFile);
        return (int) filesize($this->logFile);
    }

    /** Oublie les e-mails reçus ; $broken simule une panne du serveur d’envoi. */
    public function resetMail(bool $broken = false): void
    {
        @unlink($this->mailFile);
        @unlink($this->mailFile . '.panne');
        if ($broken) {
            touch($this->mailFile . '.panne');
        }
    }

    /** E-mails bruts envoyés depuis resetMail(). */
    public function mail(): string
    {
        return is_file($this->mailFile) ? (string) file_get_contents($this->mailFile) : '';
    }

    public function stop(): void
    {
        if (is_resource($this->process)) {
            proc_terminate($this->process);
            proc_close($this->process);
        }
        @unlink($this->logFile);
        $this->resetMail();
    }
}

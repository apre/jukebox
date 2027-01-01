<?php

namespace Jukebox\Tests\Integration;

use Jukebox\Tests\Support\Response;
use Jukebox\Tests\Support\Server;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;

/** worker.php seul, puis le vrai conteneur (Node) avec un faux yt-dlp. */
#[TestDox('Préparation de l’audio')]
final class AudioWorkerTest extends IntegrationTestCase
{
    private const TOKEN = 'jeton-de-test';
    private const CODE = 'kDF_OSyIFTU';

    private string $keyId;
    private string $directory;

    protected function setUp(): void
    {
        parent::setUp();
        Server::configure(['AUDIO_WORKER_TOKEN' => self::TOKEN]);
        $this->keyId = str_repeat('a', 64);
        $this->directory = sys_get_temp_dir() . '/jukebox-worker-' . bin2hex(random_bytes(6));
        mkdir($this->directory);
        $this->clearAudio();
    }

    protected function tearDown(): void
    {
        $this->clearAudio();
        array_map('unlink', glob($this->directory . '/*'));
        rmdir($this->directory);
    }

    private function clearAudio(): void
    {
        array_map('unlink', self::storedFiles());
    }

    /** @return list<string> */
    private static function storedFiles(): array
    {
        return glob(Server::environment()['AUDIO_PATH'] . '/*') ?: [];
    }

    private function call(string $action, ?string $id = null, string $body = '', array $headers = []): Response
    {
        return $this->visitor()->request(
            'POST',
            'worker.php?' . http_build_query(array_filter(['action' => $action, 'id' => $id])),
            $body,
            array_values($headers + ['token' => 'X-Worker-Token: ' . self::TOKEN, 'key' => 'X-Worker-Key-Id: ' . $this->keyId, 'type' => 'Content-Type: application/octet-stream'])
        );
    }

    private function form(string $action, string $id, array $fields): Response
    {
        return $this->call($action, $id, http_build_query($fields), ['type' => 'Content-Type: application/x-www-form-urlencoded']);
    }

    /** Demande un titre, présent dans une playlist du compte. */
    private function request(int $user, string $code = self::CODE, array $values = []): string
    {
        $playlist = $this->createPlaylist($user, false, ['Titre']);
        self::execute('UPDATE playlist SET yt_code = ? WHERE fk_session = ?', [$code, $playlist['id']]);
        $row = $values + ['id' => uuid7(), 'fk_user' => $user, 'yt_code' => $code, 'updated_at' => time()];
        self::execute('INSERT INTO audio_files (' . implode(', ', array_keys($row)) . ') VALUES (' . implode(', ', array_fill(0, count($row), '?')) . ')', array_values($row));
        return $row['id'];
    }

    private static function file(string $id): array
    {
        $row = self::rows('SELECT status, attempts, error, size FROM audio_files WHERE id = ?', [$id])[0];
        return [$row['status'], (int) $row['attempts'], $row['error'], $row['size'] === null ? null : (int) $row['size']];
    }

    private static function encrypted(int $audioSize = 100): string
    {
        return 'JBX1' . random_bytes(12 + $audioSize + 16);
    }

    #[TestDox('Sans jeton, ou avec un faux, la page n’existe pas')]
    public function testToken(): void
    {
        self::assertSame(200, $this->call('devices')->status);
        self::assertSame(404, $this->call('devices', null, '', ['token' => 'X-Worker-Token: faux'])->status);
        self::assertSame(404, $this->visitor()->request('POST', 'worker.php?action=devices')->status);
        self::assertSame(404, $this->visitor()->get('worker.php?action=devices')->status);

        Server::configure([]);
        self::assertSame(404, $this->call('devices', null, '', ['token' => 'X-Worker-Token: '])->status);
        self::assertSame(404, $this->visitor()->get('worker/worker.mjs')->status);
    }

    #[TestDox('N’ouvre pas de session')]
    public function testNoSession(): void
    {
        $browser = $this->visitor();
        $browser->request('POST', 'worker.php?action=devices', '', ['X-Worker-Token: ' . self::TOKEN, 'X-Worker-Key-Id: ' . $this->keyId]);
        self::assertSame([], $browser->cookies);
    }

    #[TestDox('Refuse un appel mal formé')]
    public function testInvalidCalls(): void
    {
        self::assertSame(400, $this->call('inconnue')->status);
        self::assertSame(400, $this->call('upload', '../../config')->status);
        self::assertSame(400, $this->call('devices', null, '', ['key' => 'X-Worker-Key-Id: x'])->status);
        self::assertSame(405, $this->visitor()->request('GET', 'worker.php', '', ['X-Worker-Token: ' . self::TOKEN])->status);
    }

    #[TestDox('Réserve un titre à la fois, le plus ancien d’abord')]
    public function testClaim(): void
    {
        $alice = $this->createUser('alice');
        $new = $this->request($alice, 'crblDrrcunQ', ['updated_at' => time() - 10]);
        $old = $this->request($alice, self::CODE, ['updated_at' => time() - 20]);

        self::assertSame(['id' => $old, 'user_id' => $alice, 'yt_code' => self::CODE], $this->call('claim')->json());
        self::assertSame(['working', 1, null, null], self::file($old));
        self::assertSame($new, $this->call('claim')->json()['id']);
        self::assertSame(204, $this->call('claim')->status);
    }

    #[TestDox('Garde le fichier reçu en entier, une seule fois')]
    public function testUpload(): void
    {
        $id = $this->request($this->createUser('alice'));
        $file = self::encrypted();
        self::assertSame(409, $this->call('upload', $id, $file)->status, 'Titre pas encore réservé.');
        $this->call('claim');
        self::assertSame(204, $this->call('upload', $id, $file)->status);
        self::assertSame(['ready', 1, null, strlen($file)], self::file($id));
        self::assertSame([$id . '.jbx'], array_map('basename', self::storedFiles()));
        self::assertSame($file, file_get_contents(self::storedFiles()[0]));

        self::assertSame(409, $this->call('upload', $id, self::encrypted())->status);
        self::assertSame(409, $this->form('fail', $id, ['error' => 'network'])->status);
        self::assertSame($file, file_get_contents(self::storedFiles()[0]));
        // Le ménage ne touche pas à un fichier prêt.
        $this->call('claim');
        self::assertCount(1, self::storedFiles());
    }

    #[TestDox('Refuse un fichier invalide ou trop lourd, sans rien garder')]
    public function testInvalidUpload(): void
    {
        $id = $this->request($this->createUser('alice'));
        $this->call('claim');
        foreach ([[400, ''], [400, 'JBX1'], [400, 'ID3 ' . random_bytes(100)], [413, self::encrypted(AUDIO_MAX_SIZE)]] as [$status, $body]) {
            self::assertSame($status, $this->call('upload', $id, $body)->status);
        }
        self::assertSame(204, $this->call('upload', $id, self::encrypted(AUDIO_MAX_SIZE - 32))->status);
        self::assertCount(1, self::storedFiles());
    }

    #[TestDox('Un envoi coupé en route ne laisse pas de fichier')]
    public function testInterruptedUpload(): void
    {
        $id = $this->request($this->createUser('alice'));
        $this->call('claim');
        $socket = stream_socket_client(str_replace('http://', 'tcp://', Server::instance()->url));
        fwrite($socket, "POST /worker.php?action=upload&id=$id HTTP/1.1\r\nHost: test\r\nX-Worker-Token: " . self::TOKEN . "\r\nX-Worker-Key-Id: {$this->keyId}\r\nContent-Type: application/octet-stream\r\nContent-Length: 5000\r\n\r\n" . self::encrypted());
        fclose($socket);

        // Le serveur de test traite les requêtes une par une : celle-ci passe après.
        $this->call('devices');
        self::assertSame('working', self::file($id)[0]);
        self::assertSame([], self::storedFiles());
    }

    public static function failures(): array
    {
        return [
            'passagère' => [1, '1', 'network', ['pending', 1, 'network', null]],
            'troisième essai' => [3, '1', 'network', ['failed', 3, 'network', null]],
            'définitive' => [1, '0', 'private', ['failed', 1, 'private', null]],
            'message inconnu' => [1, '0', '<b>piège</b>', ['failed', 1, 'unknown', null]],
        ];
    }

    #[DataProvider('failures')]
    #[TestDox('Note une erreur : $_dataName')]
    public function testFail(int $attempts, string $retry, string $error, array $expected): void
    {
        $id = $this->request($this->createUser('alice'), self::CODE, ['status' => 'working', 'attempts' => $attempts]);
        self::assertSame(204, $this->form('fail', $id, ['error' => $error, 'retry' => $retry])->status);
        self::assertSame($expected, self::file($id));
    }

    #[TestDox('Reprend un titre après 15 minutes sans nouvelle, trois essais au plus')]
    public function testExpiredLease(): void
    {
        $alice = $this->createUser('alice');
        $recent = $this->request($alice, 'recent_____', ['status' => 'working', 'attempts' => 1, 'updated_at' => time() - 800]);
        $expired = $this->request($alice, 'expire_____', ['status' => 'working', 'attempts' => 1, 'updated_at' => time() - 1000]);
        $last = $this->request($alice, 'dernier____', ['status' => 'working', 'attempts' => 3, 'updated_at' => time() - 1000]);

        self::assertSame($expired, $this->call('claim')->json()['id']);
        self::assertSame(2, self::file($expired)[1]);
        self::assertSame('working', self::file($recent)[0]);
        self::assertSame(['failed', 3, 'interrupted', null], self::file($last));
    }

    #[TestDox('Supprime les titres retirés des playlists du compte, et les fichiers abandonnés')]
    public function testCleaning(): void
    {
        $alice = $this->createUser('alice');
        $bob = $this->createUser('bob');
        $kept = $this->request($alice);
        $removed = $this->request($bob);
        foreach ([1, 2] as $ignored) {
            self::assertSame(204, $this->call('upload', $this->call('claim')->json()['id'], self::encrypted())->status);
        }
        touch(Server::environment()['AUDIO_PATH'] . '/' . $kept . '.00000000.part', time() - 1000);
        // La playlist d’Alice contient toujours cette vidéo : cela ne compte pas pour Bob.
        self::execute('DELETE FROM sessions WHERE fk_user = ?', [$bob]);

        self::assertSame(204, $this->call('claim')->status);
        self::assertSame([$kept], array_column(self::rows('SELECT id FROM audio_files'), 'id'));
        self::assertSame([$kept . '.jbx'], array_map('basename', self::storedFiles()));
        self::assertNotSame($kept, $removed);
    }

    #[TestDox('Donne sa clé à un appareil, une seule fois')]
    public function testDevices(): void
    {
        $alice = $this->createUser('alice');
        $id = uuid7();
        self::execute('INSERT INTO audio_devices (id, fk_user, public_key, created_at) VALUES (?, ?, ?, ?)', [$id, $alice, 'cle', time()]);
        self::assertSame([['id' => $id, 'user_id' => $alice, 'public_key' => 'cle']], $this->call('devices')->json());

        $wrapped = str_repeat('A', 512);
        self::assertSame(400, $this->form('device', $id, ['wrapped_key' => 'courte'])->status);
        self::assertSame(204, $this->form('device', $id, ['wrapped_key' => $wrapped])->status);
        self::assertSame(409, $this->form('device', $id, ['wrapped_key' => $wrapped])->status);
        self::assertSame([], $this->call('devices')->json());
    }

    /** @return array{code: int, out: string} */
    private function runProgram(array $command, array $env = []): array
    {
        $process = proc_open($command, [['file', '/dev/null', 'r'], ['pipe', 'w'], ['redirect', 1]], $pipes, null, $env + Server::environment() + ['PATH' => getenv('PATH')]);
        $out = stream_get_contents($pipes[1]);
        return ['code' => proc_close($process), 'out' => $out];
    }

    private function runWorker(array $env = []): array
    {
        $root = dirname(__DIR__, 2);
        // Le shim d’asdf lit HOME, que le faux yt-dlp ne reçoit pas tel quel : Node est appelé directement.
        $node = trim((string) shell_exec('node -p process.execPath'));
        return $this->runProgram([$node, $root . '/worker/worker.mjs', '--once'], $env + [
            'PATH' => $root . '/tests/Support/bin:' . dirname($node) . ':' . getenv('PATH'),
            'JUKEBOX_URL' => Server::instance()->url,
            'AUDIO_WORKER_TOKEN' => self::TOKEN,
            'SECRET_FILE' => $this->directory . '/secret',
            'WORK_DIRECTORY' => $this->directory,
            'WORKER_PAUSE' => '0',
        ]);
    }

    /** Déchiffre comme le ferait le téléphone, mais avec OpenSSL : contrôle le format lui-même. */
    private function decrypt(string $id, int $user, string $code): string|false
    {
        $file = file_get_contents(Server::environment()['AUDIO_PATH'] . '/' . $id . '.jbx');
        $key = hash_hkdf('sha256', hex2bin(trim(file_get_contents($this->directory . '/secret'))), 32, 'jukebox-account|' . $user);
        return openssl_decrypt(substr($file, 16, -16), 'aes-256-gcm', $key, OPENSSL_RAW_DATA, substr($file, 4, 12), substr($file, -16), "JBX1|$id|$code");
    }

    #[TestDox('Le conteneur télécharge, chiffre et dépose toute la file')]
    public function testWorker(): void
    {
        $alice = $this->createUser('alice');
        $bob = $this->createUser('bob');
        $first = $this->request($alice);
        $second = $this->request($bob);
        $private = $this->request($alice, 'prive______');
        $network = $this->request($alice, 'reseau_____');

        $result = $this->runWorker();
        self::assertSame(0, $result['code'], $result['out']);
        self::assertSame('ready', self::file($first)[0], $result['out']);
        self::assertSame('audio en clair de ' . self::CODE, $this->decrypt($first, $alice, self::CODE));
        self::assertSame('audio en clair de ' . self::CODE, $this->decrypt($second, $bob, self::CODE));
        self::assertFalse($this->decrypt($second, $alice, self::CODE));
        self::assertSame(['failed', 1, 'private', null], self::file($private));
        self::assertSame(['failed', 3, 'network', null], self::file($network));
        // Il ne reste que le secret : l’audio en clair est effacé, même après un échec.
        self::assertSame(['secret'], array_map('basename', glob($this->directory . '/*')));
        self::assertStringNotContainsString(self::TOKEN, $result['out']);
    }

    #[TestDox('Un blocage de YouTube arrête toute la file')]
    public function testBlocked(): void
    {
        $alice = $this->createUser('alice');
        $blocked = $this->request($alice, 'bloque_____', ['updated_at' => time() - 10]);
        $next = $this->request($alice);
        self::assertSame(0, $this->runWorker()['code']);
        self::assertSame(['pending', 1, 'blocked', null], self::file($blocked));
        self::assertSame(['pending', 0, null, null], self::file($next));
    }

    #[TestDox('Secret du conteneur remplacé : refusé, jusqu’à audio:reset')]
    public function testSecretReplaced(): void
    {
        $alice = $this->createUser('alice');
        $old = $this->request($alice);
        $device = uuid7();
        self::execute('INSERT INTO audio_devices (id, fk_user, public_key, wrapped_key, created_at) VALUES (?, ?, ?, ?, ?)', [$device, $alice, 'x', 'ancienne', time()]);
        $this->runWorker();
        unlink($this->directory . '/secret');

        $refused = $this->runWorker();
        self::assertSame(1, $refused['code']);
        self::assertStringContainsString('audio:reset', $refused['out']);
        self::assertSame('ready', self::file($old)[0]);

        $reset = $this->runProgram([PHP_BINARY, dirname(__DIR__, 2) . '/bin/admin.php', 'audio:reset', '--yes']);
        self::assertSame(0, $reset['code'], $reset['out']);
        self::assertSame([], self::storedFiles());
        self::assertSame([['wrapped_key' => null]], self::rows('SELECT wrapped_key FROM audio_devices'));

        self::assertSame(0, $this->runWorker()['code']);
        $new = self::rows('SELECT id FROM audio_files')[0]['id'];
        self::assertNotSame($old, $new);
        self::assertSame('audio en clair de ' . self::CODE, $this->decrypt($new, $alice, self::CODE));
    }

    #[TestDox('Le conteneur refuse un site en HTTP, et signale un mauvais jeton')]
    public function testSettings(): void
    {
        $http = $this->runWorker(['JUKEBOX_URL' => 'http://jukebox.example.com']);
        self::assertSame(1, $http['code']);
        self::assertStringContainsString('https', $http['out']);
        $token = $this->runWorker(['AUDIO_WORKER_TOKEN' => 'faux']);
        self::assertSame(1, $token['code']);
        self::assertStringContainsString('AUDIO_WORKER_TOKEN', $token['out']);
    }
}

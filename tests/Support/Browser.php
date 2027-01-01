<?php

namespace Jukebox\Tests\Support;

use RuntimeException;

/** Navigateur minimal : garde ses cookies et ne suit pas les redirections. */
final class Browser
{
    /** @var array<string, string> */
    public array $cookies = [];

    public function __construct(private readonly string $baseUrl)
    {
    }

    public function get(string $path): Response
    {
        return $this->request('GET', $path);
    }

    /** Envoie un formulaire avec le jeton CSRF de la session. */
    public function post(string $path, array $fields = []): Response
    {
        return $this->postWithoutCsrf($path, $fields + ['csrf' => $this->csrf()]);
    }

    public function postWithoutCsrf(string $path, array $fields = []): Response
    {
        return $this->request('POST', $path, http_build_query($fields), ['Content-Type: application/x-www-form-urlencoded']);
    }

    public function postJson(string $path, array $payload): Response
    {
        return $this->request('POST', $path, json_encode($payload), [
            'Content-Type: application/json',
            'X-CSRF-Token: ' . $this->csrf(),
        ]);
    }

    public function csrf(): string
    {
        // login.php affiche le formulaire aux visiteurs, index.php la déconnexion aux connectés.
        foreach (['login.php', 'index.php'] as $page) {
            if (preg_match('/name="csrf" value="([^"]+)"/', $this->get($page)->body, $matches)) {
                return $matches[1];
            }
        }
        throw new RuntimeException('Jeton CSRF introuvable.');
    }

    private function request(string $method, string $path, string $body = '', array $headers = []): Response
    {
        if ($this->cookies) {
            $pairs = array_map(fn ($name, $value) => $name . '=' . $value, array_keys($this->cookies), $this->cookies);
            $headers[] = 'Cookie: ' . implode('; ', $pairs);
        }
        $context = stream_context_create(['http' => [
            'method' => $method,
            'header' => $headers,
            'content' => $body,
            'follow_location' => 0,
            'ignore_errors' => true,
            'timeout' => 10,
        ]]);
        $content = file_get_contents($this->baseUrl . '/' . $path, false, $context);
        $lines = http_get_last_response_headers();
        if ($content === false || !$lines) {
            throw new RuntimeException('Pas de réponse pour ' . $path);
        }

        $location = '';
        foreach ($lines as $line) {
            if (stripos($line, 'Location:') === 0) {
                $location = trim(substr($line, 9));
            } elseif (preg_match('/^Set-Cookie:\s*([^=]+)=([^;]*)/i', $line, $matches)) {
                $this->cookies[$matches[1]] = $matches[2];
            }
        }
        return new Response((int) explode(' ', $lines[0])[1], $location, $content);
    }
}

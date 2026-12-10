<?php /** @noinspection PhpUnused */

namespace Cis\NetBox;

use Psr\Http\Message\ResponseInterface;

class NetBoxGraphQlResult
{
    private string $body;
    private object|null $object = null;
    private int $statusCode;
    private bool $error = false;

    public function __construct(
        private readonly ResponseInterface $response,
    )
    {
        $this->statusCode = $this->response->getStatusCode();
        $this->body = $this->response->getBody()->getContents();
        $decoded = json_validate($this->body) ? json_decode($this->body) : null;
        if (is_object($decoded)) {
            $this->object = $decoded;
        }

        // Kein JSON-Objekt (z.B. HTML-Fehlerseite eines Proxys) gilt ebenfalls als Fehler.
        $this->error = $this->object === null || property_exists($this->object, 'errors');
    }

    public function getBody(): string
    {
        return $this->body;
    }

    public function getData(): object|null
    {
        $data = $this->object?->data ?? null;
        return is_object($data) ? $data : null;
    }

    public function hasError(): bool
    {
        return $this->error;
    }

    /**
     * Liefert die Liste der GraphQL-Fehler (laut Spezifikation ein Array), sonst null.
     */
    public function getError(): array|null
    {
        $errors = $this->object?->errors ?? null;
        return is_array($errors) ? $errors : null;
    }

    public function getStatusCode(): int
    {
        return $this->statusCode;
    }
}

<?php /** @noinspection PhpUnused */

namespace Cis\NetBox;

use ArrayAccess;
use Countable;
use Iterator;
use Psr\Http\Message\ResponseInterface;
use ReturnTypeWillChange;

class NetBoxResult implements ArrayAccess, Iterator, Countable
{
    private string $body;
    private int $position = 0;
    private object|array|null $data = null;
    private int $statusCode;

    public function __construct(
        private readonly string            $netBoxEndpoint,
        private readonly ResponseInterface $response,
    ) {
        $this->statusCode = $this->response->getStatusCode();
        $this->body = $this->response->getBody()->getContents();
        if (json_validate($this->body)) {
            $this->data = json_decode($this->body);
        }
    }

    public function getBody(): string
    {
        return $this->body;
    }

    public function getStatusCode(): int
    {
        return $this->statusCode;
    }

    /**
     * Liefert die Ergebnisse immer als Liste:
     * - JSON-Array => das Array selbst
     * - Paginierte Antwort => $data->results
     * - Einzelnes Objekt (kein Fehler) => [$data]
     * - Fehler / keine Daten => []
     */
    public function getResults(): array
    {
        return match (true) {
            is_array($this->data) => $this->data,
            $this->hasResultList() => $this->data->results,
            is_object($this->data) && !$this->hasError() => [$this->data],
            default => [],
        };
    }

    /**
     * URL der nächsten Seite einer paginierten Antwort, sonst null.
     */
    public function getNextUrl(): string|null
    {
        $next = is_object($this->data) ? ($this->data->next ?? null) : null;
        return is_string($next) && $next !== '' ? $next : null;
    }

    /**
     * Hängt die Ergebnisse einer Folgeseite an (für die automatische Paginierung).
     *
     * @internal
     */
    public function appendPage(NetBoxResult $page): void
    {
        if (!$this->hasResultList()) {
            return;
        }

        $this->data->results = [...$this->data->results, ...$page->getResults()];
        $this->data->next = $page->getNextUrl();
        $this->body = json_encode($this->data);
    }

    public function first(): mixed
    {
        return array_values($this->getResults())[0] ?? null;
    }

    public function take(int $count, int $offset = 0): array|null
    {
        return array_slice($this->getResults(), $offset, $count) ?: null;
    }

    public function get(int $key): mixed
    {
        return $this->offsetGet($key);
    }

    public function last(): mixed
    {
        return array_slice($this->getResults(), -1)[0] ?? null;
    }

    public function hasError(): bool
    {
        return is_object($this->data) && property_exists($this->data, 'error');
    }

    public function getError(): mixed
    {
        return $this->hasError() ? $this->data->error : null;
    }

    public function getEndpoint(): string
    {
        return trim($this->netBoxEndpoint, '/');
    }

    public function current(): mixed
    {
        return $this->offsetGet($this->position);
    }

    public function next(): void
    {
        ++$this->position;
    }

    #[ReturnTypeWillChange]
    public function key(): int
    {
        return $this->position;
    }

    public function valid(): bool
    {
        return $this->offsetExists($this->position);
    }

    public function rewind(): void
    {
        $this->position = 0;
    }

    public function offsetExists(mixed $offset): bool
    {
        return isset($this->getResults()[$offset]);
    }

    public function offsetGet(mixed $offset): mixed
    {
        return $this->getResults()[$offset] ?? null;
    }

    public function offsetSet(mixed $offset, mixed $value): void
    {
        if (is_array($this->data)) {
            $offset === null ? $this->data[] = $value : $this->data[$offset] = $value;
        } elseif ($this->hasResultList()) {
            $offset === null ? $this->data->results[] = $value : $this->data->results[$offset] = $value;
        } elseif ($offset === 0 && is_object($value)) {
            $this->data = $value;
        }
    }

    public function offsetUnset(mixed $offset): void
    {
        if (is_array($this->data)) {
            unset($this->data[$offset]);
        } elseif ($this->hasResultList()) {
            unset($this->data->results[$offset]);
        }
    }

    public function count(): int
    {
        // Bei paginierten Antworten die Gesamtanzahl laut NetBox, sonst die Anzahl der Ergebnisse.
        return is_object($this->data) && property_exists($this->data, 'count')
            ? $this->data->count
            : count($this->getResults());
    }

    private function hasResultList(): bool
    {
        return is_object($this->data)
            && property_exists($this->data, 'results')
            && is_array($this->data->results);
    }
}

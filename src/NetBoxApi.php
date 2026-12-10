<?php /** @noinspection PhpUnused */


namespace Cis\NetBox;

use Cis\GqlBuilder\Query;
use Cis\NetBox\Api\NetBoxApiEndpoints;
use Cis\NetBox\Exceptions\NetBoxMissingAuthenticationException;
use Cis\NetBox\Exceptions\NetBoxMissingUrlException;
use Cis\NetBox\Exceptions\NetBoxUrlValidationException;
use Cis\NetBox\Exceptions\NetBoxInvalidV2TokenFormatException;
use Cis\NetBox\Exceptions\NetBoxInvalidTimeoutException;
use Cis\NetBox\Interfaces\HandlesTimeout;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Utils;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Message\ResponseInterface;

class NetBoxApi implements HandlesTimeout
{
    use NetBoxApiEndpoints;

    protected Client $client;
    private bool $error = false;
    private string $lastError = '';
    private int $limit = 50;
    private bool $autoPagination = false;
    private int $timeout;

    /**
     * @throws NetBoxMissingAuthenticationException
     * @throws NetBoxMissingUrlException
     * @throws NetBoxUrlValidationException
     * @throws NetBoxInvalidV2TokenFormatException
     * @throws NetBoxInvalidTimeoutException
     */
    public function __construct(
        protected string|null   $baseUrl = null,
        protected string|null   $apiToken = null,
        protected readonly bool $verifySsl = true,
        int $timeout = 5,
    ) {
        $this->apiToken = NetBoxToken::toAuthorizationHeader($this->apiToken);

        if ($this->baseUrl === null) {
            $this->baseUrl = getenv('NETBOX_API_URL', true) ?: null;
            if ($this->baseUrl === null) {
                throw new NetBoxMissingUrlException();
            }
        }

        $this->baseUrl = rtrim(preg_replace('/^((?:(?!api).)*).*/', '$1', $this->baseUrl), '/') . '/';
        if (!filter_var($this->baseUrl, FILTER_VALIDATE_URL)) {
            throw new NetBoxUrlValidationException();
        }

        $this->initClient($timeout);
    }

    public function getBaseUrl(): string
    {
        return $this->baseUrl;
    }

    public function getNetBoxVersion(): string|false
    {
        $this->resetError();
        $version = $this->get('', noResult: true)?->getHeader('api-version');

        if ($version === null || $version === []) {
            return false;
        } else {
            return array_shift($version);
        }
    }

    public function hasError(): bool
    {
        return $this->error;
    }

    public function getLastError(): string
    {
        return $this->lastError;
    }

    public function get(string $endpoint, array $parameters = [], bool $noResult = false): ResponseInterface|NetBoxResult|null
    {
        $this->resetError();
        try {
            $url = NetBoxUrl::forEndpoint($endpoint, $parameters);
            $response = $this->client->get(sprintf(
                '%s?%s',
                $url,
                NetBoxUrl::buildQuery($parameters + ['limit' => $this->limit])
            ));

            if ($noResult) {
                return $response;
            }

            $result = new NetBoxResult($endpoint, $response);

            if ($this->autoPagination) {
                $visited = [];
                while (($next = $result->getNextUrl()) !== null && !isset($visited[$next])) {
                    $visited[$next] = true;
                    $result->appendPage(new NetBoxResult($endpoint, $this->client->get(NetBoxUrl::toRelative($next))));
                }
            }

            return $result;
        } catch (GuzzleException $e) {
            $this->error = true;
            $this->lastError = $e->getMessage();
            return null;
        }
    }

    public function post(string $endpoint, array $parameters = []): NetBoxResult|null
    {
        return $this->requestWithBody('POST', $endpoint, $parameters);
    }

    public function put(string $endpoint, array $parameters = []): NetBoxResult|null
    {
        return $this->requestWithBody('PUT', $endpoint, $parameters);
    }

    public function patch(string $endpoint, array $parameters = []): NetBoxResult|null
    {
        return $this->requestWithBody('PATCH', $endpoint, $parameters);
    }

    public function delete(string $endpoint, array $parameters = []): NetBoxResult|null
    {
        if (array_key_exists('id', $parameters)) {
            $url = NetBoxUrl::forEndpoint($endpoint, $parameters);
            try {
                return new NetBoxResult($endpoint, $this->client->delete($url));
            } catch (GuzzleException $e) {
                $this->error = true;
                $this->lastError = $e->getMessage();
            }
            return null;
        } else {
            return $this->requestWithBody('DELETE', $endpoint, $parameters);
        }
    }

    /**
     * Sends an OPTIONS request and returns the metadata of the endpoint (name, description,
     * renders, parses and the writable fields under "actions").
     */
    public function options(string $endpoint, array $parameters = []): NetBoxResult|null
    {
        $this->resetError();
        try {
            return new NetBoxResult($endpoint, $this->client->options(NetBoxUrl::forEndpoint($endpoint, $parameters)));
        } catch (GuzzleException $e) {
            $this->error = true;
            $this->lastError = $e->getMessage();
            return null;
        }
    }

    public function graphQl(Query|string $query, array $variables = []): NetBoxGraphQlResult|null
    {
        $data = ['query' => (string) $query];
        if (!empty($variables)) {
            // GraphQL verlangt für "variables" ein JSON-Objekt. Nur diese Ebene wird erzwungen;
            // JSON_FORCE_OBJECT würde rekursiv auch Listen ([1,2]) in Objekte ({"0":1,"1":2}) umwandeln.
            $data['variables'] = (object) $variables;
        }

        $request = (new Request('POST', 'graphql/'))->withBody(
            Utils::streamFor(json_encode($data))
        );

        try {
            /** @noinspection PhpParamsInspection */
            return new NetBoxGraphQlResult($this->client->sendRequest($request));
        } catch (GuzzleException|ClientExceptionInterface $e) {
            $this->error = true;
            $this->lastError = $e->getMessage();
        }

        return null;
    }

    public function setLimit(int $limit): void
    {
        if ($limit >= 1 && $limit <= 10000) {
            $this->limit = $limit;
        }
    }

    public function resetLimit(): void
    {
        $this->limit = 50;
    }

    public function setUnlimitedResults(): void
    {
        $this->limit = 0;
    }

    /**
     * Bei aktivierter automatischer Paginierung folgt get() den "next"-Links von NetBox
     * und liefert alle Datensätze in einem NetBoxResult. Die Seitengröße bestimmt setLimit().
     */
    public function setAutoPagination(bool $enabled = true): void
    {
        $this->autoPagination = $enabled;
    }

    public function hasAutoPagination(): bool
    {
        return $this->autoPagination;
    }

    public function getTimeout(): int
    {
        return $this->timeout;
    }

    /**
     * @throws NetBoxInvalidTimeoutException
     */
    public function setTimeout(int $timeout): void
    {
        $this->initClient($timeout);
    }

    private function resetError(): void
    {
        $this->error = false;
        $this->lastError = '';
    }

    private function requestWithBody(string $method, string $endpoint, array $parameters = []): NetBoxResult|null
    {
        $this->resetError();
        try {
            $url = NetBoxUrl::forEndpoint($endpoint, $parameters);
            $request = new Request($method, $url);
            /** @noinspection PhpParamsInspection */
            $response = $this->client->sendRequest($request->withBody(Utils::streamFor(json_encode($parameters))));
            return new NetBoxResult($endpoint, $response);
        } catch (GuzzleException|ClientExceptionInterface $e) {
            $this->error = true;
            $this->lastError = $e->getMessage();
        }

        return null;
    }

    /**
     * Guzzle-Clients sind unveränderlich, daher wird bei einer Timeout-Änderung ein neuer Client erzeugt.
     * Ein Timeout von 0 bedeutet bei Guzzle: unbegrenzt warten.
     *
     * @throws NetBoxInvalidTimeoutException
     */
    private function initClient(int $timeout): void
    {
        if ($timeout < 0) {
            throw new NetBoxInvalidTimeoutException();
        }

        $this->timeout = $timeout;
        $this->client = new Client([
            'base_uri' => $this->baseUrl,
            'timeout' => $timeout,
            'allow_redirects' => ['track_redirects' => true],
            'verify' => $this->verifySsl,
            'headers' => [
                'authorization' => $this->apiToken,
                'content-type' => 'application/json',
                'accept' => 'application/json; indent=4'
            ]
        ]);
    }
}

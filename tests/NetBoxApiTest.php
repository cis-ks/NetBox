<?php

namespace Cis\NetBox\Tests;

use Cis\NetBox\Exceptions\NetBoxInvalidTimeoutException;
use Cis\NetBox\Exceptions\NetBoxMissingAuthenticationException;
use Cis\NetBox\Exceptions\NetBoxMissingUrlException;
use Cis\NetBox\Exceptions\NetBoxUrlValidationException;
use Cis\NetBox\NetBoxApi;
use Cis\NetBox\NetBoxGraphQlResult;

const NETBOX_VERSION = "4.7";
const NETBOX_TOKEN = "Bearer nbt_BP6rc0XTzvqc.NRBKVSsfMrLLJZPDOPv4LDCkq18JujTaXUh7a5Mo";
const NETBOX_API_URL = 'https://demo.netbox.dev/api';

it('Test API Generation throws exception when missing Token', function () {
    $netBoxApi = new NetBoxApi();
})->throws(NetBoxMissingAuthenticationException::class);

it('Test API Generation throws URL exception when missing', function () {
    $netBoxApi = new NetBoxApi(apiToken: 'abc');
})->throws(NetBoxMissingUrlException::class);

it('Test API Generation throws URL when wrong', function () {
    $netBoxApi = new NetBoxApi(baseUrl: 'test', apiToken: 'abc');
})->throws(NetBoxUrlValidationException::class);

it('Test Timeout defaults to 5 seconds', function () {
    $netBoxApi = new NetBoxApi(baseUrl: 'https://netbox.example/api', apiToken: 'abc');
    expect($netBoxApi->getTimeout())->toBe(5);
});

it('Test Timeout can be set via constructor and setter', function () {
    $netBoxApi = new NetBoxApi(baseUrl: 'https://netbox.example/api', apiToken: 'abc', timeout: 10);
    expect($netBoxApi->getTimeout())->toBe(10);

    $netBoxApi->setTimeout(0);
    expect($netBoxApi->getTimeout())->toBe(0);
});

it('Test Timeout throws exception when negative in constructor', function () {
    new NetBoxApi(baseUrl: 'https://netbox.example/api', apiToken: 'abc', timeout: -1);
})->throws(NetBoxInvalidTimeoutException::class);

it('Test Timeout keeps previous value when setter gets negative value', function () {
    $netBoxApi = new NetBoxApi(baseUrl: 'https://netbox.example/api', apiToken: 'abc', timeout: 7);
    expect(fn () => $netBoxApi->setTimeout(-1))->toThrow(NetBoxInvalidTimeoutException::class)
        ->and($netBoxApi->getTimeout())->toBe(7);
});

it('Test API Generation', function () {
    $netBoxApi = new NetBoxApi(baseUrl: NETBOX_API_URL, apiToken: NETBOX_TOKEN);
    $version = $netBoxApi->getNetBoxVersion();

    expect($netBoxApi)->toBeInstanceOf(NetBoxApi::class)
        ->and($netBoxApi->getBaseUrl())->toBe('https://demo.netbox.dev/')
        ->and($version)->toBe(NETBOX_VERSION);
});

it('Test GraphQL', function () {
    $netBoxApi = new NetBoxApi(baseUrl: NETBOX_API_URL, apiToken: NETBOX_TOKEN);
    $t = $netBoxApi->graphQl('query {device_list {id}}');
    expect($t)->toBeInstanceOf(NetBoxGraphQlResult::class)
        ->and($t->getData())->toBeObject()->toHaveProperty('device_list')
        ->and($t->getData()->device_list)->toBeArray();
});

it('Test Data For Circuits', function () {
    $netBoxApi = new NetBoxApi(NETBOX_API_URL, NETBOX_TOKEN);
//    fwrite(STDERR, print_r($netBoxApi->circuits()->circuits(), true));

    $device = $netBoxApi->dcim()->devices(['has_primary_ip' => '1']);
    $t = $device->getResults();
    $kl = true;
});

it('Check all Classes exists', function () {
    $schema = file_get_contents(rtrim(NETBOX_API_URL, '/') . '/schema/?format=json');

    $endpoints = array_filter(array_map(
        fn ($ep) => explode('/', preg_replace('/.*\/api\/(.*)/', '$1', $ep), 4),
        array_keys((array) json_decode($schema)->paths)
    ), fn ($ep) => !in_array($ep[0], ['schema', 'status']));

    $classes = array_unique(array_column($endpoints, 0));

    foreach ($classes as $class) {
        $endpointSlug = ucfirst(preg_replace_callback('/[-_]([a-zA-Z])/', fn ($m) => strtoupper($m[1]), $class));
        $className = 'Cis\NetBox\Api\NetBox' . $endpointSlug;
        expect(class_exists($className))->toBeTrue($className . ' don\'t exists');
    }
});

it('Check Plugin', function () {
    $netBoxApi = new NetBoxApi(NETBOX_API_URL, NETBOX_TOKEN);
});

function netBoxApiWithMockedClient(array &$history, string $responseBody = '{"data": {}}'): NetBoxApi
{
    $handler = \GuzzleHttp\HandlerStack::create(new \GuzzleHttp\Handler\MockHandler([
        new \GuzzleHttp\Psr7\Response(200, [], $responseBody),
    ]));
    $handler->push(\GuzzleHttp\Middleware::history($history));

    $netBoxApi = new NetBoxApi(baseUrl: 'https://netbox.example/api', apiToken: 'abc');
    (new \ReflectionProperty(NetBoxApi::class, 'client'))
        ->setValue($netBoxApi, new \GuzzleHttp\Client(['base_uri' => 'https://netbox.example/', 'handler' => $handler]));

    return $netBoxApi;
}

it('GraphQL request keeps lists in variables as JSON arrays', function () {
    $history = [];
    netBoxApiWithMockedClient($history)->graphQl(
        'query ($ids: [ID!]) { device_list(filters: {id: {in_list: $ids}}) { id } }',
        ['ids' => [1, 2, 3], 'filter' => ['name' => 'x', 'tags' => ['a', 'b']]]
    );

    expect((string) $history[0]['request']->getBody())->toBe(
        '{"query":"query ($ids: [ID!]) { device_list(filters: {id: {in_list: $ids}}) { id } }",'
        . '"variables":{"ids":[1,2,3],"filter":{"name":"x","tags":["a","b"]}}}'
    );
});

it('GraphQL request encodes variables as JSON object even if given as list', function () {
    $history = [];
    netBoxApiWithMockedClient($history)->graphQl('query { device_list { id } }', ['a', 'b']);

    expect(json_decode((string) $history[0]['request']->getBody())->variables)
        ->toEqual((object) ['0' => 'a', '1' => 'b']);
});

it('GraphQL request omits empty variables', function () {
    $history = [];
    netBoxApiWithMockedClient($history)->graphQl('query { device_list { id } }');

    expect((string) $history[0]['request']->getBody())->toBe('{"query":"query { device_list { id } }"}');
});

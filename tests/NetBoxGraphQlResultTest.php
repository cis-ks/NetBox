<?php

namespace Cis\NetBox\Tests;

use Cis\NetBox\NetBoxGraphQlResult;
use GuzzleHttp\Psr7\Response;

it('GraphQL result handles a non-JSON body like a proxy error page', function () {
    $html = '<html><body><h1>502 Bad Gateway</h1></body></html>';
    $result = new NetBoxGraphQlResult(new Response(200, ['content-type' => 'text/html'], $html));

    expect($result->hasError())->toBeTrue()
        ->and($result->getData())->toBeNull()
        ->and($result->getError())->toBeNull()
        ->and($result->getBody())->toBe($html)
        ->and($result->getStatusCode())->toBe(200);
});

it('GraphQL result handles an empty body', function () {
    $result = new NetBoxGraphQlResult(new Response(200, [], ''));

    expect($result->hasError())->toBeTrue()
        ->and($result->getData())->toBeNull();
});

it('GraphQL result handles valid JSON that is not an object', function (string $body) {
    $result = new NetBoxGraphQlResult(new Response(200, [], $body));

    expect($result->hasError())->toBeTrue()
        ->and($result->getData())->toBeNull()
        ->and($result->getError())->toBeNull();
})->with(['array' => '[1, 2]', 'string' => '"text"', 'number' => '42', 'null' => 'null']);

it('GraphQL result returns data of a valid response', function () {
    $result = new NetBoxGraphQlResult(new Response(200, [], '{"data": {"device_list": []}}'));

    expect($result->hasError())->toBeFalse()
        ->and($result->getData())->toEqual((object) ['device_list' => []])
        ->and($result->getError())->toBeNull();
});

it('GraphQL result returns errors of an error response', function () {
    $result = new NetBoxGraphQlResult(new Response(200, [], '{"errors": [{"message": "boom"}]}'));

    expect($result->hasError())->toBeTrue()
        ->and($result->getError())->toEqual([(object) ['message' => 'boom']]);
});

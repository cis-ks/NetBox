# PHP NetBox API/GraphQL Client

This is a simple fluent-based PHP client for the [NetBox](https://github.com/netbox-community/netbox/) API.

## Installation

```
composer require cis-bv/netbox-client
```

## Create Client-Instance

The URL (with or without /api) and the NetBox-Token can either be provided directly by passing to the Class Constructor or via (OS-provided) Environment-Variables:

```php
use Cis\NetBox\NetBoxApi;

// direct passing
$netBoxApi = new NetBoxApi('https://demo.netbox.dev', '3d7d31797de934a99a527a620514130980937b4c');

// using the Environment-Variables (OS or set)
putenv(NETBOX_API_URL, 'https://demo.netbox.dev');
putenv(NETBOX_TOKEN, '3d7d31797de934a99a527a620514130980937b4c');
$netBoxApi = new NetBoxApi();
```

## API

All API calls are made fluently and are based on the URL of the endpoint.
For Hypen-based paths, you need to convert it to camelCase:

For retrieving data, you omit the "Get"-Method. All filters ar passed in an array:
```php
use Cis\NetBox\NetBoxApi;

$netBoxApi = new NetBoxApi();

// Getting all Console-Ports
$consolePorts = $netBoxApi->dcim()->consolePorts();

// Getting all Console-Ports for a specific device
$consolePorts = $netBoxApi->dcim()->consolePorts(['device_id' => 12]);

// Using named Parameters for filter
$consolePorts = $netBoxApi->dcim()->consolePorts(device_id: 12);
```

For all Non-Get-Operations add the necessary Method to the End of the function name:

- ``Create`` for adding Models
- ``Put`` or ``Patch`` for updating Models
- ``Delete`` for deleting Models 

```php
// Creating a new Console Port
$consolePorts = $netBoxApi->dcim()->consolePortsCreate([
    'device' => 245,
    'name' => 'con'
]);
```

For Referencing a direct instance of a Model you need to add ById between the path and method and also reference the ID as the first parameter:

```php
use Cis\NetBox\NetBoxApi;
$netBoxApi = new NetBoxApi();

//Get a specific Interface:
$netBoxApi->dcim()->interfacesById(12);

//Delete a specific Console Port:
$netBoxApi->dcim()->consolePortsByIdDelete(234);
```

Filters with multiple values are passed as an array. They are sent as repeated query parameters (`role=a&role=b`), as NetBox expects:

```php
$devices = $netBoxApi->dcim()->devices(['role' => ['access-switch', 'core-switch']]);
```

## Options (Endpoint Metadata)

Add `Options` to the function name to send an OPTIONS request. NetBox then returns the metadata of the endpoint instead of objects: name, description, supported content types and, under `actions`, the writable fields with their types and choices:

```php
use Cis\NetBox\NetBoxApi;
$netBoxApi = new NetBoxApi();

// Metadata of the list endpoint (e.g. fields available for POST)
$options = $netBoxApi->dcim()->devicesOptions()->first();
echo $options->name . PHP_EOL;

foreach ($options->actions->POST ?? [] as $field => $definition) {
    echo $field . ': ' . $definition->type . PHP_EOL;
}

// Metadata of a single object (e.g. fields available for PUT)
$options = $netBoxApi->dcim()->devicesByIdOptions(12)->first();

// Plugins and generic endpoints work the same way
$netBoxApi->plugins('example')->virtualCircuitOptions();
$netBoxApi->options('dcim/devices');
```

`Options` is available for every endpoint that supports GET.

## Pagination

By default, NetBox returns results page by page. The page size can be changed with `setLimit()` (default: 50):

```php
$netBoxApi->setLimit(250);   // page size (1 - 10000)
$netBoxApi->resetLimit();    // back to 50
```

### Automatic Pagination

With automatic pagination enabled, the client follows the `next` links returned by NetBox and collects all pages into a single `NetBoxResult`. You get all matching objects without handling offsets yourself:

```php
use Cis\NetBox\NetBoxApi;

$netBoxApi = new NetBoxApi();
$netBoxApi->setAutoPagination();   // enable (pass false to disable)
$netBoxApi->setLimit(1000);        // optional: larger pages mean fewer requests

$devices = $netBoxApi->dcim()->devices(['site' => 'dc-1']);

count($devices);                   // total number of matching devices
foreach ($devices as $device) {    // iterates over all pages
    echo $device->name . PHP_EOL;
}

$netBoxApi->hasAutoPagination();   // true
```

Notes:

- Automatic pagination is **disabled** by default. Enable it explicitly.
- It applies to all GET requests of the client instance, including plugin endpoints.
- The `next` links are resolved against the configured base URL. This also works behind a reverse proxy when NetBox reports a different scheme or host.
- If a following page fails, the request returns `null`, and `getLastError()` holds the error message.

## GraphQL

To perform a GraphQL query you simply passing an Instance of the ``Cis\GqlBuilder\Query``-Class or a simple string with the query.

```php
use Cis\NetBox\NetBoxApi;
use Cis\GqlBuilder\Query;

$netBoxApi = new NetBoxApi();
$query = Query::create('device_list', selectionSet: ['id', 'name']);

$allDevices = $netBoxApi->graphQl($query);
```

## Return

All Functions return either an ``NetBoxResult`` or ``NetBoxGraphQlResult`` in case of a GraphQL-Query.

You can iterate over ``NetBoxResult`` and use it as Array, even if it is just on instance of a model.

It also holds additional information about the request:

```php
use Cis\NetBox\NetBoxApi;
$netBoxApi = new NetBoxApi();

$consolePorts = $netBoxApi->dcim()->consolePorts();

//Retrieve the status code of the request
$statusCode = $consolePorts->getStatusCode();

//Retrieve the plain Body
$body = $consolePorts->getBody();

//Retrieve the Result(s) always as array:
$results = $consolePorts->getResults();

//Use Result as Array
foreach ($consolePorts as $consolePort) {
    echo $consolePort->id . PHP_EOL;
}
```

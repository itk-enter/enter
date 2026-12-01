# Enter

We use [ITK-dev docker setup] and [Task](https://taskfile.dev/) for development:

``` shell
task site:install
```

``` shell
task site:update
task site:open
```

Run `task` to see what cool task are available.

## Adapter

Takes an open-data set, converts it to [NGSI-LD], and upserts it into the
context broker.

``` text
source feed (JSON)
  → SourceInterface implementation   maps fields, fixes quirks, picks the data model
    → NgsiEntity                     normalized NGSI-LD: Property / GeoProperty / Relationship
      → NgsiLdBroker                 POST /ngsi-ld/v1/entityOperations/upsert
        → context broker
```

After the upsert the import deletes the source's entities it no longer yields: records gone from the feed, and records a
split feed now sorts into another source's model. An import that yields nothing deletes nothing, as an empty feed is
likelier an outage than every record gone.

``` shell
task import                                                                 # list the available sources
task import -- mtm_spatialmaps-handicap-parking-spot                        # import one
task import -- mtm_spatialmaps-handicap-parking-spot --dry-run --limit 5    # print the payload instead
```

To import every source in one run:

``` shell
task import:all
```

The command imports the sources one after another, each in a PHP process of its own. A failing source does not stop the
run, and the command exits with a failure code if any source failed.

### The nightly import on the server

On the server, [supercronic](https://github.com/itk-dev/documentation/blob/main/docs/web/server/supercronic.md) runs
the jobs in [`crontab.prod`](crontab.prod) in the `phpfpm` container. Each night, it imports all the sources at 01:00
and runs all the merges at 05:00, in the time zone of the container (Europe/Copenhagen). `CRONFILE` in
`docker-compose.server.override.yml` selects the file. Thus the jobs do not run in development.

Both commands exit with a failure code if a source or a merge failed. Supercronic counts the failed runs of each job.
It publishes the counters on `/cron-metrics`, behind the ITK metrics login.

The merges read what the broker has. If the import of a source failed, its merges use the data of its last successful
import.

### Sources

To add a data source, add a [`SourceInterface`](src/Source/SourceInterface.php) implementation. The easiest way is to
extend [`AbstractSource`](src/Source/AbstractSource.php). Declare the source with the
[`#[Definition]`](src/Source/Definition.php) attribute, and implement `createNgsiEntity()`:

```php
<?php

use App\Geo\Wgs84Transformer;
use App\Ngsi\NgsiEntity;
use App\Source\AbstractSource;
use App\Source\DataType;
use App\Source\Definition;

#[Definition(
    id: 'my-source',
    title: 'My source with some cool data',
    description: '',
    publisher: 'Me',
    contact: 'me@example.com',
    landingPage: 'https://my-data.example.com',
    accessUrl: 'https://my-data.example.com/data',
    dataType: DataType::GeoJSON,
    mediaType: 'application/geo+json',
    crs: 'EPSG:4326',
    model: 'MyModel',
    contextUrl: '',
    updateFrequency: 'daily',
    licence: null,
    omittedFields: [],
    dataset: 'my-source',
    datasetTitle: 'My source with some cool data',
)]
final class MySource extends AbstractSource
{
    public function createNgsiEntity(array $data, Wgs84Transformer $transformer): ?NgsiEntity
    {
        …
    }
}
```

A source publishes one model. A feed that mixes kinds of record — say single bays and whole facilities — is split
over one source per kind, each keeping only its own records, and the sources name the data set they share with
`dataset` and `datasetTitle`. The import refuses an entity of any other model than the source's own.

Run

``` shell
php bin/console app:source:list
```

list all data sources.

The sources are also published on `/sources` as a page and on `/sources.json` for programs.

### Reading a source's data

Every entity carries a `sourceId` attribute holding the id of the source it came from, and each entry in
`/sources.json` carries an `entities_url` that reads them back out of the broker, which nginx serves under
`/ngsi-ld/v1/`. Asked for `application/geo+json` in the simplified format, the broker answers in plain GeoJSON:

``` shell
curl --silent \
  --header 'Accept: application/geo+json' \
  --header 'Link: <https://raw.githubusercontent.com/smart-data-models/dataModel.Parking/master/context.jsonld>; rel="http://www.w3.org/ns/json-ld#context"; type="application/ld+json"' \
  'http://enter.local.itkdev.dk/ngsi-ld/v1/entities?q=sourceId=="mtm_spatialmaps-handicap-parking-on-street"&format=simplified&limit=1000&count=true'
```

The `Link` header names the source's context (`context_url` in the list), which is what lets the broker answer
with the attribute names the source declared. The broker returns at most 1000 entities per request, states the
total in the `NGSILD-Results-Count` response header and points to the next page in its own `Link` response
header.

### The metadata of the data models

Enter publishes the attributes that the data of each version of each data model can have, with their types and
allowed values. A recipient uses it to read the data, for example to select the form element for an attribute.

- `/models.json` lists the models, their versions and the current version of each model.
- `/models/{model}.json` goes to the current version, for example `/models/PublicToilet.json`.
- `/models/{model}/{version}.json` gives one version, for example `/models/PublicToilet/0.0.2.json`.
- Each data set in `/sources.json` has `model_version` and `metadata_url`. Both are null if no file comes from the
  model and the ref of the data set.

Each attribute is the JSON Schema from the model, with the NGSI-LD type in `x-ngsi`. An attribute that enter adds,
for example `sourceId`, has `"origin": "enter"`.

The metadata is in `models/{model}/{version}.json`. A file does not change after it is made, so that a recipient can
read the metadata of an old version. When a data set selects a new version of a model, write its file:

``` shell
task models:metadata
```

`app.model_locations` in `config/packages/model_metadata.yaml` gives the repository and the folder of each model on
GitHub, without a version. Keep this list by hand. Each model that a data set uses must have an entry.

The `contextUrl` of each data set gives the ref: a tag, for example `Bench/v0.0.1`, or the hash of a commit. A branch,
for example `master`, can change, so the command refuses it. For each model and ref, the command reads the version from
`$schemaVersion` in `schema.json`, and the attributes from `model.yaml`. It writes a file for each version without a
file.

`src/Source/ModelContext.php` has the context URL of each model, and the sources use it. To move the sources of a
model to a new version, change the ref there, and run the command. A test fails if a data
set uses a ref without a file. `task models:metadata -- --check` also compares the files with the repositories.

A repository can change a schema and keep its version. If a data set moves to such a ref, the test fails, because the
version has a file from another ref. Compare the two schemas. Then run `task models:metadata -- --force` to write the
file again. A recipient then gets other metadata for the same version.

`app.model_metadata` in the same file can change what the endpoints serve: it can omit attributes, and it can give an
enum to a string or fewer values to an enum. The config is empty by default, so the endpoints serve all the
attributes.

`app.model_metadata` also describes the keys that the sources of each model put in `additionalInformation`, with
their type. The repository of the model does not have them. If you add a key to a source or a merge, describe it
there. A test imports the test sources from their fixtures, runs the test merges, and fails if a key or its type is
missing.

Design decisions are recorded in [docs/adr](docs/adr/README.md).

[NGSI-LD]: https://www.etsi.org/committee/cim

## Broker

A [Scorpio Broker](https://scorpio.readthedocs.io/) is part of the development setup.

``` shell
docker compose exec phpfpm curl --silent http://scorpio.local:9090/ngsi-ld/v1/types | jq
```

If you're using the [ITK-dev docker setup], the broker can also be
accessed on <http://scorpio.enter.local.itkdev.dk/>, e.g.

``` php
curl --silent http://scorpio.enter.local.itkdev.dk/ngsi-ld/v1/types | jq
```

## Message queue

The app sends messages with [Symfony Messenger](https://symfony.com/doc/current/messenger.html). RabbitMQ (the
`rabbit` service) holds the messages until a worker handles them. On the server, the `supervisor` service runs the
worker. In development, run the worker yourself:

``` shell
docker compose exec phpfpm bin/console messenger:consume --all -vv
```

The worker handles the messages of all the transports. The remote lookups use the `lookups` transport. If a service
has a request limit of its own, give it a transport of its own:

1. In `config/packages/rate_limiter.yaml`, add a limiter with the request limit of the service.
2. In `config/packages/messenger.yaml`, copy the `lookups` transport. Change the names of the exchange, the queue and
   the rate limiter.
3. In `when@test` in the same file, add the transport as `in-memory://`.
4. Give the name of the transport in `#[AsLocationLookup(transport: …)]` of the service.

In prod, each lookup logs to stdout on the channel `lookup.<lookup id>`.

The RabbitMQ management interface shows the queues. To find its port, run `docker compose port rabbit 15672`. The
user is `user` and the password is `password`.

[ITK-dev docker setup]: https://github.com/itk-dev/devops_itkdev-docker/

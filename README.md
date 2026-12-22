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

Enter describes the attributes that the data of each data model can have, with their types and allowed values. A
recipient uses it to read the data, for example to select the form element for an attribute. The metadata is in
`models/`:

- `models/{version}/{model}.json`: the metadata of each model, for example `models/v1/Bench.json`.
- `models/{version}/index.json`: the type of each model, as the broker gives it, with the path of its file and the
  version of the model. To find the metadata of a type from the broker, look up the type in the index.
- `models/index.json`: the index of the newest version in `latest`, and each version with the path of its index.

Each attribute is the JSON Schema from the model, with the NGSI-LD type in `x-ngsi`. An attribute that enter adds,
for example `sourceId`, has `"origin": "enter"`. Each file also tells `type` (the IRI of the model in its context),
`modelVersion` (`$schemaVersion` of the model) and `source` (the ref and the URLs of the files of the model).

The version of the metadata is not the version of a model, and not the release of enter. The newest version is the
folder with the highest number, and the code uses it. The command writes a new version each time the metadata
changes. A folder that is on `develop` never changes, because entities and readers use it.

`src/Source/ModelContext.php` is the only place of the version of each model. It has the ref of each model (a tag
or a commit), the context URL that the sources use, and the URLs of `schema.json` and `model.yaml`. Do not use a
branch, for example `master`, because a branch can change.

#### Change the metadata, step by step

1. **You change something that changes the metadata.** For example:
   - a ref or a URL in `ModelContext`, or a new model in `ModelContext::MODELS`;
   - an attribute in `config/packages/enter_attributes.yaml`;
   - an omit, an enum or a key of `additionalInformation` in `config/packages/model_metadata.yaml`;
   - a source or a merge that puts a new attribute or a new key of `additionalInformation` on its entities.
2. **Run the tests.** `EntitiesFitTheMetadataTest` imports the test sources and runs the test merges. If an entity
   has an attribute or a key that the metadata does not have, the test fails. Describe a new key in
   `model_metadata.yaml`. Then go to step 3.
3. **Write the metadata.** Run `task models:metadata`. It needs the network. The command fetches each model at its
   ref, and makes the metadata. If the metadata is the same as in the newest version, it tells "No changes". If not,
   it tells the next version, for example `v2`, and asks to continue. Then it writes the folder of that version.
   - If you run the command again in the same branch, it writes one more version. To write your new version again,
     give `--replace`: `task models:metadata -- --replace`. Use it only for a version that is not on `develop`.
4. **Check the result.** Run the tests again. You can also run `task models:metadata -- --check`, which makes the
   metadata again and fails if the files do not fit the code.
5. **Commit** the folder of the version and `models/index.json`, with your change.

CI finds each step that you forgot, and a change to a version that is on `develop`:

| Problem                                      | The check in CI that fails                                       |
|----------------------------------------------|------------------------------------------------------------------|
| An attribute or a key has no description     | "Run tests": `EntitiesFitTheMetadataTest`                        |
| You did not run `task models:metadata`       | "Check the metadata of the data models": `--check`, with network |
| A model in `ModelContext` has no file        | "Run tests": `MetadataFilesTest`                                 |
| The change edits a folder that `develop` has | "Check that the metadata of a merged version did not change"     |

If the last check fails, for example after `--replace` on a version that is on `develop`:

1. Restore the folder, for example `git checkout origin/develop -- models/v1`.
2. Run `task models:metadata` without `--replace`, and commit the new folder.

Nginx serves the metadata as static files:

- `/models/{version}/{model}.json`, for example `/models/v1/Bench.json`. A merged folder never changes, so the file
  can be cached for a long time.
- `/models/{version}/index.json`: the type of each model, with the path of its file.
- `/models/index.json`: the index of the newest version in `latest`, and each version with the path of its index.

The app sends `/models/latest/{model}.json` to the file of the model in the newest version, for example
`/models/v1/Bench.json`. The redirect can be cached for 5 minutes.

The app also shows the metadata as pages. The front page links to `/models`:

- `/models`: each version, the newest first, with the number of models and a link to the index.
- `/models/{version}`: each model in the version, with its type in the broker and a link to its file.
- `/models/latest`: redirects to the page of the newest version.

Each data set in `/sources.json` has `model_version`, `metadata_url` and `metadata_version`, in the version that the
code uses.
Each entity has `metadataVersion`, the newest version of the metadata when the app made the entity. A recipient
finds the metadata of an entity in `/models/{metadataVersion}/index.json`, under the type of the entity.
`/sources` and the page of each data set show the model as, for example, "ParkingSpot 0.1.0 · Dokumentation ·
Attributter (JSON)".

The config is in two files in `config/packages/`:

- `enter_attributes.yaml`: the attributes that enter puts on each entity, as JSON Schema.
- `model_metadata.yaml`: changes to the metadata of a model. It can omit attributes, and it can give an enum to a
  string or fewer values to an enum. It also describes the keys that the sources and the merges of each model put in
  `additionalInformation`, with their type. If you add a key to a source or a merge, describe it there. A test imports
  the test sources from their fixtures, runs the test merges, and fails if a key or its type is missing.

### Entities that clients post

A client is an app that posts entities to the application, for example an app where a person reports a bench. The
clients are in the env variable `APP_CONTRIBUTION_CLIENTS`, as JSON. Each client has an id, a title and a publisher.
The contact and the licence are optional. A client can post each model.

```sh
APP_CONTRIBUTION_CLIENTS='{
  "enter-maps": {
    "title": "Enter maps",
    "publisher": "Aarhus Kommune"
  }
}'
```

The application makes one data set for each client and model, with the source id `contrib:<client>:<model>`, for
example `contrib:enter-maps:Bench`. Each entity that the client posts gets this id as its `sourceId`. These data
sets:

- are on `/sources` and in `/sources.json`, in the group of their model;
- are inputs of the merges of their model, and their licence counts for the licence of the merge;
- are not imported, because they have no feed.

To add a client on a server:

1. Add an entry to `APP_CONTRIBUTION_CLIENTS` in `.env.local`, without `key_hash`.
2. Run `bin/console app:contribution:key <client>`. It shows a new key one time, and the variable with the hash of the
   key in the entry.
3. Replace `APP_CONTRIBUTION_CLIENTS` in `.env.local` with the variable that the command shows.
4. Run `bin/console app:contribution:clients`. It checks the JSON and shows the clients. If there is an error, correct
   it before the next request, because the pages that show the clients fail with an error.
5. Give the key to the client.

The application reads `.env.local` at each request. A new client needs no new release.

A client sends its key in each request to `/api/`, as `Authorization: Bearer <key>`. The application stores only the
SHA-256 hash of the key. To change a key, run `app:contribution:key` again and replace the variable. The old key then stops
working.

A client posts one entity with `POST /api/entities`, as JSON in the simplified form of NGSI-LD. The post must have
`type` (the full type, from `/models/{version}/index.json`), `metadataVersion` and `location`. It can have
`contributor` and each attribute of the model. The application validates the post against the metadata of that
version, and stores it as a new entity in the data set of the client and the model. The answer is `201` with the id.
A post cannot have `id`, so it never changes an entity that exists. See `EntityReceiver`.

The API refuses a request without a valid key with `401`. Traffic limits apply, with `429` and `Retry-After`:

- each client: 60 requests each minute and 1000 each day;
- all the clients together: 600 requests each minute;
- each IP address: 10 keys that are not valid each minute. Then the address gets no more tries for the rest of the
  minute.

The limits are in `config/packages/rate_limiter.yaml`. The errors are in `application/problem+json`. The site on the
staging server has basic auth, but `/api/` has a Traefik router without it, in `docker-compose.server.override.yml`.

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

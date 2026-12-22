# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

* [PR-220](https://github.com/itk-enter/enter/pull/220)
  Added `POST /api/entities`, which stores the post of a client as a new entity in the broker
* [PR-219](https://github.com/itk-enter/enter/pull/219)
  Added an API key for each client, `app:contribution:key`, and the traffic limits of `/api/`
* [PR-216](https://github.com/itk-enter/enter/pull/216)
  Added `EntityValidator`, which checks an entity against the metadata of its model in a version
* [PR-217](https://github.com/itk-enter/enter/pull/217)
  Added the clients that post entities in `APP_CONTRIBUTION_CLIENTS`, and their data sets on `/sources`
* [PR-215](https://github.com/itk-enter/enter/pull/215)
  Made the merges read the entities of their models by type, from all the data sets in the broker
* [PR-214](https://github.com/itk-enter/enter/pull/214)
  Added ADR 010 on the entities that clients post to the application
* [PR-213](https://github.com/itk-enter/enter/pull/213)
  Fixed `ModelController`, which stopped the app after a merge
* [PR-212](https://github.com/itk-enter/enter/pull/212)
  Added pages for the versions of the metadata on `/models`, and linked them from the front page and `/sources`
* [PR-211](https://github.com/itk-enter/enter/pull/211)
  Added `/models/latest/{model}.json`, which redirects to the newest version of the metadata of the model
* [PR-209](https://github.com/itk-enter/enter/pull/209)
  Gave each entity the version of the metadata of its model, in `metadataVersion`
* [PR-208](https://github.com/itk-enter/enter/pull/208)
  Served the metadata of the data models on `/models`, with a list of the versions, and linked it on `/sources`
* [PR-207](https://github.com/itk-enter/enter/pull/207)
  Added the metadata of the data models in `models/`, and the command `app:model:metadata`
* [PR-206](https://github.com/itk-enter/enter/pull/206)
  Made the pages with Twig components, and added `RawElementsTest` to make sure that the pages use them.
  Translated the pages into Danish and English, with Danish as the default language
* [PR-205](https://github.com/itk-enter/enter/pull/205)
  Wrote the migrations with the Schema API of Doctrine, and made PHPStan refuse `addSql()` in the migrations.
  Moved the queries of `ImportHistory` to repository classes
* [PR-200](https://github.com/itk-enter/enter/pull/200)
  Tidied the docs
* [PR-201](https://github.com/itk-enter/enter/pull/201)
  Security updates
* [PR-198](https://github.com/itk-enter/enter/pull/198)
  Added an overview of the conflation conflicts
* [PR-171](https://github.com/itk-enter/enter/pull/171)
  Rewrote the API page, added the logo and a footer, and applied the ITK Aarhus design system
* [PR-169](https://github.com/itk-enter/enter/pull/169)
  Turned the front page into links to the subpages
* [PR-168](https://github.com/itk-enter/enter/pull/168)
  Added the import history to `/sources`
* [PR-192](https://github.com/itk-enter/enter/pull/192)
  Rejected the attribute names that NGSI-LD reserves
* [PR-188](https://github.com/itk-enter/enter/pull/188)
  Added a test coverage check to CI
* [PR-186](https://github.com/itk-enter/enter/pull/186)
  Streamlined the calls to the broker
* [PR-194](https://github.com/itk-enter/enter/pull/194)
  Pinned Scorpio to version 6.0.2
* [PR-182](https://github.com/itk-enter/enter/pull/182)
  Ran the nightly import and the merges with supercronic
* [PR-181](https://github.com/itk-enter/enter/pull/181)
  Imported the sources of one feed right after each other
* [PR-180](https://github.com/itk-enter/enter/pull/180)
  Imported each source in a process of its own in `app:source:import-all`
* [PR-179](https://github.com/itk-enter/enter/pull/179)
  Separated the conflation from the import
* [PR-178](https://github.com/itk-enter/enter/pull/178)
  Made `app:conflation:run` continue after a failed merge
* [PR-176](https://github.com/itk-enter/enter/pull/176)
  Added retries and longer timeouts to the feed client
* [PR-175](https://github.com/itk-enter/enter/pull/175)
  Marked imports as failed when their process stopped
* [PR-174](https://github.com/itk-enter/enter/pull/174)
  Allowed only one import of a source at a time
* [PR-173](https://github.com/itk-enter/enter/pull/173)
  Stopped an import that would delete too many entities
* [PR-172](https://github.com/itk-enter/enter/pull/172)
  Added an architecture diagram
* [PR-158](https://github.com/itk-enter/enter/pull/158)
  Recorded the entities that each import added and removed
* [PR-157](https://github.com/itk-enter/enter/pull/157)
  Recorded each import of a source
* [PR-156](https://github.com/itk-enter/enter/pull/156)
  Changed `SourceReader` to return the raw feed
* [PR-155](https://github.com/itk-enter/enter/pull/155)
  Turned off the history in Scorpio
* [PR-152](https://github.com/itk-enter/enter/pull/152)
  Added the tables of the import history: `Feed` and `SourceImport`
* [PR-151](https://github.com/itk-enter/enter/pull/151)
  Added MariaDB and Doctrine
* [PR-154](https://github.com/itk-enter/enter/pull/154)
  Security updates
* [PR-135](https://github.com/itk-enter/enter/pull/135)
  Added the merge `merged-benches` of the benches and picnic tables from OSM and GM Park
* [PR-147](https://github.com/itk-enter/enter/pull/147)
  Added the address to the MTM parking sources
* [PR-145](https://github.com/itk-enter/enter/pull/145)
  Pointed the landing page of the MTM toilet sources to their data set on opendata.dk
* [PR-143](https://github.com/itk-enter/enter/pull/143)
  Added the OSM picnic tables as a source
* [PR-125](https://github.com/itk-enter/enter/pull/125)
  Added the GM Park benches and picnic tables as sources
* [PR-121](https://github.com/itk-enter/enter/pull/121)
  Fixed the /test map, which hid every test data set
* [PR-123](https://github.com/itk-enter/enter/pull/123)
  Improved how the parking merge uses the shapes of the sites
* [PR-118](https://github.com/itk-enter/enter/pull/118)
  Spread the bays of a parking site along it with GEOS
* [PR-116](https://github.com/itk-enter/enter/pull/116)
  Replaced the home-made geometry in Shape with GEOS
* [PR-120](https://github.com/itk-enter/enter/pull/120)
  Removed the unused transform methods from GeometryHelper
* [PR-131](https://github.com/itk-enter/enter/pull/131)
  Added a transport, a rate limiter and a log channel for the lookups
* [PR-130](https://github.com/itk-enter/enter/pull/130)
  Added the lookup messages and the handler that updates the merged entities
* [PR-128](https://github.com/itk-enter/enter/pull/128)
  Added the lookup interface and the `lookups` option of a merge
* [PR-127](https://github.com/itk-enter/enter/pull/127)
  Added Symfony Messenger with RabbitMQ
* [PR-126](https://github.com/itk-enter/enter/pull/126)
  Added ADR 008 on remote lookups through a message queue
* [PR-108](https://github.com/itk-enter/enter/pull/108)
  Added Geos extension to PHP
* [PR-110](https://github.com/itk-enter/enter/pull/110)
  Added the merge of disabled parking bays and on-street sites into ParkingSpots
* [PR-106](https://github.com/itk-enter/enter/pull/106)
  Loosen rules set by merge-by-location and introduce restated records.
* [PR-103](https://github.com/itk-enter/enter/pull/103)
  Typed a one-bay OSM parking area as OnStreetParking or OffStreetParking, not ParkingSpot
* [PR-109](https://github.com/itk-enter/enter/pull/109)
  Applied the coding practices and the ASD-STE100 rules in CLAUDE.md to the code
* [PR-99](https://github.com/itk-enter/enter/pull/99)
  * Added event listener for SourcesImportedEvent
* [PR-113](https://github.com/itk-enter/enter/pull/113)
  Hid the test data sets without entities on the /test map
* [PR-111](https://github.com/itk-enter/enter/pull/111)
  Upgraded the Scorpio database to PostGIS 18 and added the Woodpecker deploy to staging
* [PR-98](https://github.com/itk-enter/enter/pull/98)
  Fixed merged data sets breaking the /test map
* [PR-90](https://github.com/itk-enter/enter/pull/90)
  Added conflation diagram svgs and markdown.
* [PR-94](https://github.com/itk-enter/enter/pull/94)
  Consolidated ADR 007.
* [PR-93](https://github.com/itk-enter/enter/pull/93)
  Consolidated ADR 006.
* [PR-91](https://github.com/itk-enter/enter/pull/91)
  Consolidated ADR 005.
* [PR-85](https://github.com/itk-enter/enter/pull/85)
  Consolidated ADR 004.
* [PR-83](https://github.com/itk-enter/enter/pull/83)
  Grouped the conflation classes into Data, Spatial, Pipeline and Io
* [PR-82](https://github.com/itk-enter/enter/pull/82)
  Listed the merged data sets on /sources, in sources.json and on the map
* [PR-81](https://github.com/itk-enter/enter/pull/81)
  Added the public toilet merge and MajorityWins, an optional conflict-resolution approach
* [PR-80](https://github.com/itk-enter/enter/pull/80)
  Added creating and publishing merged entities, and app:conflation:run
* [PR-79](https://github.com/itk-enter/enter/pull/79)
  Added the conflation fetch step, reading records from the broker
* [PR-89](https://github.com/itk-enter/enter/pull/89)
  Added WithinAreaOrRadius, the default augmentation
* [PR-88](https://github.com/itk-enter/enter/pull/88)
  Added SourceAuthority, an optional conflict-resolution approach
* [PR-87](https://github.com/itk-enter/enter/pull/87)
  Added the default merge by location for conflation, matching points and areas one-to-one, closest first
* [PR-86](https://github.com/itk-enter/enter/pull/86)
  Added the core of the conflation pipeline: the Conflation attribute, the abstract class of each step, and the
  checks between steps
* [PR-68](https://github.com/itk-enter/enter/pull/68)
  Added app:source:import-all, and a SourcesImportedEvent dispatched when a
  run over several sources is done
* [PR-73](https://github.com/itk-enter/enter/pull/73)
  Added the default matching engine for merging by location
* [PR-72](https://github.com/itk-enter/enter/pull/72)
  Added ADR 007 on augmenting merged entities in conflation
* [PR-71](https://github.com/itk-enter/enter/pull/71)
  Added ADR 006 on resolving conflicts in conflation
* [PR-70](https://github.com/itk-enter/enter/pull/70)
  Added ADR 005 on merging conflation records by location
* [PR-69](https://github.com/itk-enter/enter/pull/69)
  Added ADR 004 on the conflation pipeline, and asked ADRs for plain wording and examples
* [PR-60](https://github.com/itk-enter/enter/pull/60)
  * Split the OSM and MTM handicap parking sources into one source per
    model, sharing a data set.
  * Deleted entities a source no longer yields.
  * Cached source responses.
  * Reported entities the broker rejects.
  * Added the kind of facility to OSM off-street parking.
  * Grouped the `/test` map by model, coloured by data set.
* [PR-59](https://github.com/itk-enter/enter/pull/59)
  Added the osm-bench source for benches from OpenStreetMap, published under
  the Bench data model
* [PR-41](https://github.com/itk-enter/enter/pull/41)
  * Replaced the Septima widget on `/test` with a MapLibre developer map
  * Drew each test source from the broker, toggled on and off per source
  * Served Bootstrap and MapLibre through the importmap instead of CDN tags
  * Marked the generated `config/reference.php` and `symfony.lock` so GitHub collapses them in diffs
* [PR-40](https://github.com/itk-enter/enter/pull/40)
  Stamped every entity with the id of its source, and published the list of sources on `/sources` and `/sources.json`
* [PR-57](https://github.com/itk-enter/enter/pull/57)
  Used nginx as proxy for Scorpio
* [PR-56](https://github.com/itk-enter/enter/pull/56)
  Mapped the toilet sources onto the PublicToilet data model, and added
  the osm-public-toilet and findtoilet-public-toilet sources
* [PR-50](https://github.com/itk-dev/enter/pull/50)
  Consolidated the seven draft ADRs into three finalized ones, and added
  a adr file for future planned ADRs.
* [PR-51](https://github.com/itk-enter/enter/pull/51)
  Removed ADR 008 on vocabulary fallback outside Smart Data Models
* [PR-46](https://github.com/itk-dev/enter/pull/46)
  Added mtm_spatialmaps-toilet-city source
* [PR-45](https://github.com/itk-dev/enter/pull/45)
  Update public toilet source with mtm_spatialmaps-toilet-other
* [PR-43](https://github.com/itk-enter/enter/pull/43)
  Added a findToilet source importer
* [PR-42](https://github.com/itk-enter/enter/pull/42)
  Added ADR for decisions on vocabs outside smart data models
* [PR-35](https://github.com/itk-dev/enter/pull/35)
  Removed DDEV setup
* [PR-31](https://github.com/itk-dev/enter/pull/31)
  Made test sources independent from real sources
* [PR-28](https://github.com/itk-dev/enter/pull/28)
  Aligned the test setup with the new importer approach
* [PR-24](https://github.com/itk-dev/enter/pull/24)
  Refactored sources and releated services
* [PR-25](https://github.com/itk-dev/enter/pull/25)
  Add housing for custom attributes
* [PR-10](https://github.com/itk-dev/enter/pull/10)
  Added test data setup
* [PR-19](https://github.com/itk-dev/enter/pull/19)
  Declare source metadata in an `#[AsDataSource]` attribute on the source class
* [PR-12](https://github.com/itk-dev/enter/pull/12)
  Add source definition as class
* [PR-9](https://github.com/itk-dev/enter/pull/9)
  Refactored source import
* [PR-7](https://github.com/itk-dev/enter/pull/7)
  Refactored source definition
* [#5](https://github.com/itk-dev/enter/pull/5)
  * Added osm-handicap-parking.
* [#3](https://github.com/itk-dev/enter/pull/3)
  * Import command that reads a geospatial feed, reprojects it to WGS84 and upserts it to an NGSI-LD broker.
  * A committed record per data set — feed, CRS, model, DCAT-AP metadata.
  * An extension point for adding data sets, a test suite, and architecture decision records.
  * Source manifest validated against a Symfony config tree and read during container warm-up, so a malformed
    entry fails the build rather than the one import that selects it.

[Unreleased]: https://github.com/itk-dev/enter

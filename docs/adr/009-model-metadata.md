# 009: Metadata of the data models, with a version of its own

| Field              | Value                                                  |
|--------------------|--------------------------------------------------------|
| **Created By**     | Martin Yde Granath                                     |
| **Date**           | 2026-11-30                                             |
| **Decision Maker** | ITK Dev team                                           |
| **Stakeholders**   | ITK Dev developers, data consumers, future maintainers |
| **Status**         | Draft                                                  |

## Context

The data sets follow data models (002). An entity in the broker does not tell the type of an attribute or the values
that the attribute can have. A recipient that shows or filters the data needs this, for example to select a form
element or the options of a filter.

A repository of data models keeps each model in a folder, with a JSON Schema for each attribute. The application
selects the version of each model with the URL of its context, at a tag or a commit, in its code. The application also
adds attributes and keys of its own, and a configuration can change the description of a model. Thus a release of
the application decides the full description of each model. A model version does not: two releases can describe one
model version in two ways. A recipient can keep a configuration that it made for an older release, so the description
of an older release must stay available.

This ADR serves to decide where the description of each model comes from, how it is versioned, and how a recipient
gets it.

### Drivers

- Functional: a recipient reads the attributes, types and allowed values of a model, also for an older version.
- Functional: a description that a recipient read does not change later.
- Non-functional: no database, no broker and no network when a recipient reads a description.
- Non-functional: few concepts for the developers who keep it.
- Non-functional: the number of files grows with the changes, not with the releases.

### Options Considered

**Version by the model.** One description for each version of each model, at `/models/{model}/{version}.json`, with
the version from the schema. The address matches the standard that the data follows. But the application adds its own
attributes and configuration, so one model version can need two descriptions. A configuration change also changes the
description of old versions, and a repository can change a schema and keep its version. The application must find the
version of each data set at runtime.

**Version by the release of the application, with a copy for each release.** One description of each model for each
release, at `/models/{release}/{model}.json`. Each release has a full and fixed set. But each release copies each
description, also if nothing changed. After many releases, most files are copies.

**Version by the release of the application, with an index for each release.** Each different description is one
file, named by a hash of its content. Each release has an index that maps each model to its file. A release without
changes adds only a small index. But the files need hashes, indexes, a release step that writes the index, and a
removal of the files that no index has. A recipient reads the index first, and a file name does not tell a version.

**A version of its own.** The descriptions have one version, for example `v3`, which goes up each time a description
changes. All the descriptions of a version are in one folder, at `/models/{version}/{model}.json`. The release of the
application does not change the version. A folder copies the descriptions that did not change, but only when another
description changes.

## Decision

The descriptions have a version of their own.

Each description is one JSON file. It has each attribute of the model as the repository describes it, the attributes
that the application adds, and the changes of the configuration. It also tells the version of the model and the tag or
commit that it comes from. It tells what the data is, not how to show it. The recipient selects form elements and
labels.

The newest version is the folder with the highest number. The application uses it. A command makes the descriptions
and compares them with the newest version. If they changed, it writes the next version. If not, it writes nothing. A
test fails if the newest folder does not match the code. A check on each pull request fails if the change edits a
folder that the base branch has, so a merged folder never changes.

Each folder has an index that maps the type of each model, as the broker gives it, to its description. A list of the
versions gives the index of each version and of the newest version. The web server serves the folders and the list as
static files. Each entity tells the version of the descriptions that the application used when it made the entity.

The code keeps one list with the ref of each model and the addresses of its context and its schema. This list is the
only place of the version of a model, and the data sets take their context from it. The command reads the schema at
that ref. The ref is a tag or a commit, not a branch, because a branch can change.

For example, a model "Kiosk" at version 1.2.0 gets a new attribute of the application. The version goes from `v2` to
`v3`. A later release of the application without changes keeps `v3`:

| Folder | Model version of `Kiosk` | Attribute `openingNote` |
|--------|--------------------------|-------------------------|
| `v2`   | 1.2.0                    | not there               |
| `v3`   | 1.2.0                    | there                   |

The configuration can omit attributes, give allowed values to a text attribute or fewer values to an attribute with
allowed values, and describe the keys of `additionalInformation`. It cannot make a description that the model does
not allow. The description tells what the configuration changed. A test imports each test source and runs each test
merge, and fails if an entity has an attribute or a key that the description does not have.

The descriptions are not kept in the broker, because the broker changes the JSON Schema keys when it expands
JSON-LD. They are not kept in the application database, because they depend only on the code.

## Consequences

### Positive

- One version, in one place. A recipient does not have to combine a model version and a release.
- A description never changes. A change to the configuration or to the code comes in a new version.
- A release without changes adds nothing. The number of folders grows only when a description changes.
- The address tells the version, and the files have plain names. There are no hashes, indexes or release step.
- Each data set must select a tag or a commit. A model cannot change without a change in the code.
- The web server serves static files. The application has no code for the endpoints, and no lookup at runtime.
- An entity tells its version, so a recipient finds the description of each entity.

### Negative / Trade-offs

- A second run of the command in one branch writes one more version. An option writes the newest version again, and
  the check on the pull request finds a wrong use of it.
- A new version copies the descriptions that did not change.
- The version does not tell if a change breaks a recipient. If a recipient needs this, the version can get a minor
  part later, for example `v3.1`.
- The list of the models and the keys of `additionalInformation` are kept by hand. A test finds a key that is
  missing from the test data, but not a key that the test data does not have.

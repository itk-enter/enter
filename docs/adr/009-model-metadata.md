# 009: Metadata of the data models, versioned with the application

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

### Options Considered

**Version by the model.** One description for each version of each model, at `/models/{model}/{version}.json`, with
the version from the schema. The address matches the standard that the data follows. But the application adds its own
attributes and configuration, so one model version can need two descriptions. A configuration change also changes the
description of old versions, and a repository can change a schema and keep its version. The application must find the
version of each data set at runtime.

**Version by the release of the application, with a copy for each release.** One description of each model for each
release, at `/models/{release}/{model}.json`. Each release has a full and fixed set, and the web server serves static
files. But each release copies each description, also if nothing changed. After many releases, most files are copies.

**Version by the release of the application, with an index for each release.** Each different description is one
file. Each release has an index that tells which file describes each model in that release. A release without changes
adds only a small index. A recipient that starts from a release reads the index first.

## Decision

The application versions the descriptions by its release, with an index for each release.

Each description is one JSON file. It has each attribute of the model as the repository describes it, the attributes
that the application adds, and the changes of the configuration. It also tells the version of the model, the tag or
commit that it comes from, and the release that published it first. It tells what the data is, not how to show it.
The recipient selects form elements and labels.

The name of a file is the model, the date when the content appeared first (UTC), and a hash of the content, for
example `Kiosk-2026-12-01_398e89f1.json`. If the content exists already, the command uses that file and does not make
a new one. A file never changes. The index of a release maps each model to its file. `latest` is the index of the
newest release, and `unreleased` is the index for the code that has no release yet. The web server serves the files
and the indexes as static files.

A command writes the files and the index `unreleased`. A test fails if they do not match the code. The release step
copies `unreleased` to the index of the release and to `latest`. Each entity tells the release that made it.

A list in the configuration gives the place of each model, as addresses with the ref as a placeholder. The ref comes
from the context URL of the data sets, which the code keeps at one place for each model. The command reads the schema
at that ref. A context URL on a branch is not accepted, because a branch can change.

For example, a model "Kiosk" at version 1.2.0 gets a new attribute of the application in release 2.4.0. Release 2.5.0
changes nothing:

| Index          | `Kiosk`                          | Model version | Attribute `openingNote` |
|----------------|----------------------------------|---------------|-------------------------|
| `2.3.0`        | `Kiosk-2026-11-02_5c1d7e0a.json` | 1.2.0         | not there               |
| `2.4.0`        | `Kiosk-2026-12-01_398e89f1.json` | 1.2.0         | there                   |
| `2.5.0`        | `Kiosk-2026-12-01_398e89f1.json` | 1.2.0         | there                   |
| `latest`       | `Kiosk-2026-12-01_398e89f1.json` | 1.2.0         | there                   |

The configuration can omit attributes, give allowed values to a text attribute or fewer values to an attribute with
allowed values, and describe the keys of `additionalInformation`. It cannot make a description that the model does
not allow. The description tells what the configuration changed. A test imports each test source and runs each test
merge, and fails if an entity has an attribute or a key that the description does not have.

The descriptions are not kept in the broker, because the broker changes the JSON Schema keys when it expands
JSON-LD. They are not kept in the application database, because they depend only on the code.

## Consequences

### Positive

- One version: the release of the application. A recipient does not have to combine a model version and a release.
- A description never changes. A change to the configuration or to the code comes in a new file and a new release.
- A release without changes adds only an index. The number of files grows only when a description changes.
- Each data set must select a tag or a commit. A model cannot change without a change in the code.
- The web server serves static files. The application has no code for the endpoints, and no lookup at runtime.
- Each change to a description is a new file, which a review shows.
- An entity tells its release, so a recipient finds the description of each entity.

### Negative / Trade-offs

- A recipient that starts from a release reads the index, then the file. The list of data sets links to the file.
- The address of a file does not tell the release. The file and the indexes tell it.
- The release step must write the index. If it does not, the release has no descriptions. A check on the release
  branch prevents this.
- The places of the models and the keys of `additionalInformation` are kept by hand. A test finds a key that is
  missing from the test data, but not a key that the test data does not have.
- An environment without a release, for example development, uses `unreleased`.

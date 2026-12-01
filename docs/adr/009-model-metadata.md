# 009: Metadata of the data models as versioned files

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

A repository of data models keeps each model in a folder. The folder has a JSON Schema with the version of the model,
and a JSON Schema for each attribute, with its type, its allowed values and its NGSI-LD type. A data set selects a
version with the URL of the context at a tag or a commit. Some repositories have no tags. The context URL does not
tell where the folder of the model is. A model can change, and a recipient can keep a configuration that it made for
an older version. Thus the description of an older version must stay available.

This ADR serves to decide where the description of each model version comes from, where it is kept, and how a
recipient gets it.

## Decision

The application publishes one JSON description for each version of each model, at a URL that includes the model and
the version. The description has each attribute of the model as the repository describes it, and the attributes that
the application adds to each entity. It tells what the data is, not how to show it. The recipient selects form
elements and labels.

A command makes the descriptions from the repositories of the models and writes them as files in the code repository,
one file for each version. A file does not change after it is made. A developer runs the command when a data set
selects a new version. A test fails if a data set uses a version without a file.

A list in the configuration gives the repository and the folder of each model, without a version. People keep the list
by hand. The command reads the schema in that folder, at the tag or the commit in the context URL of each data set, and
takes the version from the schema. Thus the command does not search a repository, and does not guess the folder from
the context URL. A context URL on a branch is not accepted, because a branch can change.

A configuration can change what the application serves, without a change to the files. It can omit attributes, and it
can give allowed values to a text attribute or fewer values to an attribute with allowed values. It cannot make a
description that the model does not allow. The response tells what the configuration changed.

| Change in the configuration                 | Result in the response                          |
|---------------------------------------------|-------------------------------------------------|
| Omit an attribute                           | The attribute is not there. It is in `omitted`. |
| Allowed values for a text attribute         | The attribute has `enum`, and `overridden`.     |
| Fewer allowed values than the model has     | The attribute has the fewer values.             |
| Values that the model does not have         | Not possible. A test fails.                     |

The sources put keys in an attribute of the application, `additionalInformation`. The repository of the model does
not describe these keys. The configuration describes them for each model, with their type. A test imports each test
source and fails if a key that the source gives is not in the configuration.

The descriptions are not kept in the broker, because the broker changes the JSON Schema keys when it expands
JSON-LD, and because the descriptions would show among the data. They are not kept in the application database,
because a description depends only on the model version and the code, and both are in the code repository.

## Consequences

### Positive

- A recipient can read the description of the version that its data or its configuration follows, also an old one.
- Each change to a description is a change to a file, which a review shows.
- The endpoints need no database, no broker and no network. Tests and new installations have the descriptions.
- The command reads two files for each version that a data set uses. It needs no list of tags.

### Negative / Trade-offs

- A new version of a model reaches the application only when a developer runs the command and commits the files.
- Each data set must select a tag or a commit. A data set that follows a branch makes the command fail.
- The list of folders is kept by hand. If a repository moves a model to another folder, the command fails with "not
  found" until a developer changes the list. Each new model needs an entry.
- The keys of `additionalInformation` are kept by hand. They are the same for all versions of a model, unless an
  entry for one version changes them.
- If two refs of a model have the same version, only one ref can have the file. A test fails for the other ref.
- A change to the configuration changes the response for each version that it applies to, at the next deploy.
- An entity does not tell its version. A recipient gets the version from the list of data sets.

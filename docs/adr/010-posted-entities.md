# 010: Entities that clients post, validated against the metadata

| Field              | Value                                                   |
|--------------------|---------------------------------------------------------|
| **Created By**     | Martin Yde Granath                                      |
| **Date**           | 2026-12-08                                              |
| **Decision Maker** | ITK Dev team                                            |
| **Stakeholders**   | ITK Dev developers, client developers, data consumers   |
| **Status**         | Draft                                                   |

## Context

The application imports data sets from feeds (001). Some data has no feed: a person who uses an app reports a location
of something that is not in any data set. The app is a client of the application, and it must add the entity to the
broker.

The metadata of each model has a version of its own (009). A client builds its forms against one version. When a new
version comes, not all clients update at the same time. The entity must tell which client and which person added it,
so that the person can find their entities again. The application must not depend on data that a client keeps about
the person. A client logs the person in with OpenID Connect and gets the same user id at each login.

This ADR serves to decide how a client adds entities, which rules an entity must fit, and how an entity tells who
added it.

### Drivers

- Functional: a client adds one entity, with images, and gets the id of the entity.
- Functional: an entity fits the metadata of its model, in a version that the client selects.
- Functional: each entity tells the client and the person that added it, and the merges include it.
- Functional: a client can remove the identifier of a person from its entities.
- Non-functional: no client can flood the application or the broker.
- Non-functional: little code, and no personal data in the application database.

### Options Considered

**Clients write to the broker.** Each client gets access to the broker and upserts its entities. This needs no new
code in the application. But the broker does not check an entity against the metadata, a client can change the
entities of other data sets, and the application cannot limit the traffic or store the images.

**Clients publish a feed.** Each client publishes its entities, and the application imports them as a source. This
uses the import that exists. But each client must host a feed, a new entity comes only with the next import, and the
client does not get the id of the entity.

**Clients post to the application.** The application has an endpoint. It checks the key of the client, validates the
entity against the metadata, and upserts it into the broker. The client gets the id at once. But the application
gets an endpoint, authentication, traffic limits and the storage of images.

## Decision

Clients post to the application, at `POST /api/entities`.

- Each client has an API key in a configuration file, with its name, licence and the models it can post. Limits apply
  to each key, to all keys together, and to failed attempts to log in.
- The post holds one entity as simple JSON, with its type, location and version of the metadata. The client can give
  an existing version, not only the newest. The application validates the entity against the description of the model
  in that version, and keeps that version on the entity. A description of a version never changes (009), so the
  application needs no code for each version.
- The application validates and upserts in the request. If the broker is not available, the post fails.
- The posts of a client are a data set, one for each model. For example, the benches from the client `parkapp` are the
  data set `contrib-parkapp-bench`. A merge can then prefer or leave out the data of one client, as it can with an
  imported data set.
- Today a merge reads only the imported data sets. The merges will read all the entities of their models by type, so
  the merges also include the posted entities.
- The post can hold a `contributor`: an identifier that only the client can trace back to a person. The application
  stores it as an attribute, as any other, and does not interpret it. It stores it in the broker only.
- A client can remove `contributor` from its own entities. The client gets the consent of the person and manages its
  users. The application does not.

For example, the client `parkapp` posts a bench for a person with the identifier `3f9a`:

| Attribute         | Value                                          | From            |
|-------------------|------------------------------------------------|-----------------|
| `id`              | `urn:ngsi-ld:Bench:contrib-parkapp-bench-6f1c` | the application |
| `name`            | Bench at the lake                              | the client      |
| `metadataVersion` | `v3`                                           | the client      |
| `contributor`     | `3f9a`                                         | the client      |
| `sourceId`        | `contrib-parkapp-bench`                        | the API key     |

## Consequences

### Positive

- Each entity fits a published description of its model, also when a client has not updated to the newest version.
- Each entity tells the client and the person that added it. A client finds the entities of a person by the
  identifier, and the application needs no table of persons.
- The posted entities are data sets like the others: on the list of the data sets, with a licence, and in the merges.
- The application database holds no personal data.

### Negative / Trade-offs

- The identifier is public in the broker, so it shows which entities come from the same person. Copies that others
  took before a client removed it stay. The client and the organisation must agree on the legal basis.
- The broker holds entities of more than one version of the metadata. A recipient must read the version of each entity.
- A merge that puts at most one record of each data set in a group does not merge two posts of the same thing from one
  client. A merge strategy for posted entities is a later decision.
- The application gets authentication, traffic limits and the storage of images, which it did not have.

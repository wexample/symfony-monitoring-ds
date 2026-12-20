## The screen

| Route | Path | |
|---|---|---|
| `monitoring_index` | `GET /monitoring/` | the incidents, filtered by `?status=` — `active` (the default), a status, `all` —, paged by `?page=`; the heartbeats under them |
| `monitoring_incident_show` | `GET /monitoring/incidents/{id}` | one incident and its decisions |
| `api_monitoring_incident_decide` | `POST /_api/monitoring/incident/{id}/{acknowledge\|resolve\|ignore}` | body `{"note": "…"}`, the note optional; answers `{status}` |

A decision is taken by the signed-in user, kept as who changed the status. The one already standing is not offered again.

## In the menu

The list joins a menu group of its own, `MonitoringController::MENU_GROUP`. An application draws the group where it wants it — the entry is there for whoever may open the page:

```twig
{{ menu_items('monitoring') }}
```

## What other bundles add, and what is added to theirs

Zones (`page_sections`, design system) let a bundle draw a part of another's page without either requiring the other.

| Zone | Opened by | Handed | Joined by |
|---|---|---|---|
| `monitoring_incident` (`MonitoringController::ZONE_INCIDENT`) | the page of an incident, between what it is and what is decided | the `id` of the incident, the `type` and the `key` of what it is about, the dates it was seen `from` and `to` (UTC) | `symfony-remote-traffic-ds`: for a remote, the requests that failed meanwhile and what each was answered |
| `remote` (`MonitoringController::ZONE_REMOTE`) | `symfony-remote-traffic-ds`, in the page of a remote's traffic | the `key` of the remote | `monitoring_section_remote`: the ten incidents of that remote last seen, whatever became of them, each leading to its page |

An application adds to the page of an incident the same way — the runs of a task under the incident of its heartbeat, say: a route carrying `#[PageSection(MonitoringController::ZONE_INCIDENT)]`, reading `type` and `key` from its address and answering nothing when the incident is not its business.

A section is drawn for whoever may open it: someone reading the incidents and not the traffic gets the page of the incident without the requests. Opened alone, a section is no page — a 404.

The texts of the statuses, severities and source types are in `assets/common/monitoring.trans.yml`; a source type the application names itself shows as it is, unless the application translates it under the same domain.

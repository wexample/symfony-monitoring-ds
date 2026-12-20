## Architecture

Under `Wexample\SymfonyMonitoringDs\` (PSR-4 on `src/`), the shape of symfony-remote-ds:

- src/Controller/Pages/MonitoringController.php, the pages: the list reads symfony-monitoring's `IncidentRepository` (`findByStatuses()`, `countByStatuses()`, `countPerStatus()` for the filter's counts) and `HeartbeatService::getStates()`; the incident page, one incident, and the zone it opens — handed the dates of the incident said in UTC, as they were written. The same controller serves the section joining the page of a remote (`findBySource()`), a fragment drawn by assets/partials/source-incidents.html.twig in the words of the list.
- src/Api/Controller/IncidentController.php, the decision: the body is src/Api/Dto/DecideIncidentDto.php, validated by symfony-api's `#[ValidateRequestContent]` before the method runs; the decision goes to `IncidentService`.
- src/Security/MonitoringAccessVoter.php grants both to the configured role, so the controllers name one attribute.

The assets: `pages/monitoring/index` and `pages/monitoring/incident` — the latter's script posts the decision with its note and reloads —, and `partials/markers.html.twig`, the macros drawing an incident's status, severity and source the same way on both pages, in the design system's markers.

## Tests

tests/Integration/MonitoringScreenTest.php runs the pages in an application that has `symfony-remote-traffic-ds` as well (tests/Fixtures/App/AppKernel.php), read by three people — the incidents and the traffic, the incidents only, the traffic only: the list and its menu group, the page of an incident with and without what its remote was answered, the page of a remote's traffic with and without its incidents.

<?php

namespace Wexample\SymfonyMonitoringDs\Controller\Pages;

use DateTimeImmutable;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Wexample\SymfonyDesignSystem\Attribute\MenuItem;
use Wexample\SymfonyDesignSystem\Attribute\PageSection;
use Wexample\SymfonyLoader\Controller\AbstractPagesController;
use Wexample\SymfonyMonitoring\Class\IncidentSource;
use Wexample\SymfonyMonitoring\Enum\IncidentStatus;
use Wexample\SymfonyMonitoring\Repository\IncidentRepository;
use Wexample\SymfonyMonitoring\Service\HeartbeatService;
use Wexample\SymfonyMonitoringDs\Security\MonitoringAccessVoter;
use Wexample\SymfonyMonitoringDs\Traits\SymfonyMonitoringDsBundleClassTrait;

/**
 * The incidents — the active ones by default, a status at a time, the last seen
 * first — and the heartbeats; an incident on a page of its own, with what can
 * be decided about it; and, in the page another bundle gives a remote, the
 * incidents of that remote. Access follows wexample_symfony_monitoring_ds.access_role.
 */
#[Route(path: '/monitoring/', name: 'monitoring_')]
#[IsGranted(MonitoringAccessVoter::ATTRIBUTE)]
final class MonitoringController extends AbstractPagesController
{
    use SymfonyMonitoringDsBundleClassTrait;

    public const string ROUTE_INDEX = 'monitoring_index';

    public const string ROUTE_INCIDENT_SHOW = 'monitoring_incident_show';

    public const string ROUTE_SECTION_REMOTE = 'monitoring_section_remote';

    /** The menu group the screens join: an application draws it with `menu_items()`. */
    public const string MENU_GROUP = 'monitoring';

    /**
     * The zone the page of an incident opens to what other bundles know of
     * what it is about — the traffic of a remote: a section joining it is
     * handed the `id` of the incident, the `type` and the `key` of its source,
     * and the dates it was seen `from` and `to`.
     */
    public const string ZONE_INCIDENT = 'monitoring_incident';

    /**
     * The zone the page of one remote opens (symfony-remote-traffic-ds), handed
     * the `key` of the remote: joined here by its incidents.
     */
    public const string ZONE_REMOTE = 'remote';

    /** The filter of the list: the active incidents, one status, or all. */
    public const string FILTER_ACTIVE = 'active';

    public const string FILTER_ALL = 'all';

    private const int PER_PAGE = 50;

    /** How many incidents the page of their source tells. */
    private const int PER_SOURCE = 10;

    #[Route(path: '', name: 'index', methods: [Request::METHOD_GET])]
    #[MenuItem(self::MENU_GROUP, 0)]
    public function index(
        Request $request,
        IncidentRepository $incidents,
        HeartbeatService $heartbeats,
    ): Response {
        $filter = $request->query->getString('status', self::FILTER_ACTIVE);
        $statuses = match (true) {
            self::FILTER_ALL === $filter => [],
            null !== IncidentStatus::tryFrom($filter) => [IncidentStatus::from($filter)],
            default => IncidentStatus::active(),
        };
        $pagesCount = max(1, (int) ceil($incidents->countByStatuses($statuses) / self::PER_PAGE));
        $page = min($pagesCount, max(1, $request->query->getInt('page', 1)));

        return $this->renderPage('index', [
            'incidents' => $incidents->findByStatuses($statuses, self::PER_PAGE, ($page - 1) * self::PER_PAGE),
            'counts' => $incidents->countPerStatus(),
            'statuses' => IncidentStatus::cases(),
            'page' => $page,
            'pages_count' => $pagesCount,
            'heartbeats' => $heartbeats->getStates(),
        ]);
    }

    #[Route(path: 'incidents/{id}', name: 'incident_show', requirements: ['id' => Requirement::UUID], methods: [Request::METHOD_GET])]
    public function incident(
        string $id,
        IncidentRepository $incidents,
    ): Response {
        $incident = $incidents->find($id) ?? throw $this->createNotFoundException();

        return $this->renderPage('incident', [
            'incident' => $incident,
            'zone' => self::ZONE_INCIDENT,
            'zone_parameters' => [
                'id' => $id,
                'type' => $incident->getSourceType(),
                'key' => $incident->getSourceKey(),
                'from' => self::inUtc($incident->getFirstSeenAt()),
                'to' => self::inUtc($incident->getLastSeenAt()),
            ],
        ]);
    }

    /**
     * In the page of one remote: its incidents, the last seen first, whatever
     * became of them. A fragment, drawn where the zone is.
     */
    #[Route(path: '_sections/remote', name: 'section_remote', methods: [Request::METHOD_GET])]
    #[PageSection(self::ZONE_REMOTE, 0)]
    public function remoteSection(
        Request $request,
        IncidentRepository $incidents,
        RequestStack $requests,
    ): Response {
        // Drawn in the page that opens the zone, with what that page loaded: alone, it is no page.
        if (null === $requests->getParentRequest()) {
            throw $this->createNotFoundException();
        }

        return $this->render('@WexampleSymfonyMonitoringDsBundle/partials/source-incidents.html.twig', [
            'incidents' => $incidents->findBySource(IncidentSource::remote($request->query->getString('key')), self::PER_SOURCE),
        ]);
    }

    /**
     * An incident is dated in UTC and read back in the server's own zone: the
     * same wall time, said in UTC again for whoever is handed it.
     */
    private static function inUtc(DateTimeImmutable $date): string
    {
        return $date->format('Y-m-d\TH:i:s').'+00:00';
    }
}

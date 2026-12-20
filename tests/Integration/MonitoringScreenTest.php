<?php

namespace Wexample\SymfonyMonitoringDs\Tests\Integration;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Wexample\PhpRemote\Class\RemoteCall;
use Wexample\SymfonyCheck\Enum\Severity;
use Wexample\SymfonyDesignSystem\Attribute\MenuItem;
use Wexample\SymfonyDesignSystem\Service\RouteGroupRegistry;
use Wexample\SymfonyMonitoring\Class\IncidentSource;
use Wexample\SymfonyMonitoring\Repository\IncidentRepository;
use Wexample\SymfonyMonitoring\Service\IncidentService;
use Wexample\SymfonyMonitoringDs\Controller\Pages\MonitoringController;
use Wexample\SymfonyMonitoringDs\Tests\Fixtures\App\Entity\Member;
use Wexample\SymfonyRemoteTraffic\Service\TrafficRecorder;

/**
 * An application watching two remotes and a nightly task, read by three
 * people: one who sees the incidents and the traffic, one the incidents only,
 * one the traffic only. The screens of the incidents, and what they share with
 * those of the traffic — each drawing a part of the other's page.
 */
class MonitoringScreenTest extends WebTestCase
{
    private KernelBrowser $client;

    private IncidentRepository $incidents;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        // Everything is kept in memory: a kernel started again between two requests would start without it.
        $this->client->disableReboot();
        $entityManager = self::getContainer()->get(EntityManagerInterface::class);
        (new SchemaTool($entityManager))->createSchema($entityManager->getMetadataFactory()->getAllMetadata());

        foreach ([
            'admin@app.test' => ['ROLE_ADMIN', 'ROLE_TRAFFIC'],
            'watcher@app.test' => ['ROLE_ADMIN'],
            'auditor@app.test' => ['ROLE_TRAFFIC'],
        ] as $email => $roles) {
            $entityManager->persist(new Member($email, $roles));
        }

        $entityManager->flush();

        $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));

        /** @var TrafficRecorder $recorder */
        $recorder = self::getContainer()->get('test.traffic_recorder');

        foreach ([
            // remote, address, status, when, excerpt
            ['kraken', 'https://api.kraken.test/0/public/Ticker?pair=XBTEUR', 200, '-20 seconds', null],
            ['kraken', 'https://api.kraken.test/0/private/Balance', 503, '-10 seconds', '<h1>Service unavailable</h1>'],
            ['ecb', 'https://data.ecb.test/rates.xml', 500, '-10 seconds', 'Internal error'],
            // Long before the incident: another story.
            ['kraken', 'https://api.kraken.test/0/private/Ledgers', 502, '-3 days', 'Bad gateway'],
        ] as [$remote, $url, $status, $when, $excerpt]) {
            $recorder->record(new RemoteCall($remote, 'GET', $url, $status, 120.0, null, $excerpt, 0, 30, $now->modify($when)));
        }

        $recorder->flush();

        /** @var IncidentService $service */
        $service = self::getContainer()->get('test.incident_service');
        $service->raise(IncidentSource::remote('kraken'), 'slow', Severity::Warning, 'Answered in 9 s.');
        $service->recover(IncidentSource::remote('kraken'), 'slow');
        $service->raise(IncidentSource::remote('kraken'), 'call_failed', Severity::Error, 'HTTP 503 returned by api.kraken.test.');
        $service->raise(IncidentSource::remote('ecb'), 'unreadable', Severity::Error, 'HTTP 500 returned by data.ecb.test.');
        $service->raise(IncidentSource::heartbeat('app:import:nightly-run'), 'late', Severity::Error, 'Not run since yesterday.');

        $this->incidents = self::getContainer()->get('test.incident_repository');
    }

    private function signIn(string $email): void
    {
        $this->client->loginUser(
            self::getContainer()->get(EntityManagerInterface::class)->getRepository(Member::class)->findOneBy(['email' => $email]),
            'main'
        );
    }

    private function get(string $address): string
    {
        $this->client->request('GET', $address);

        return (string) $this->client->getResponse()->getContent();
    }

    private function incidentAddress(IncidentSource $source, string $code): string
    {
        return '/monitoring/incidents/'.$this->incidents->findOneBy(['fingerprint' => $source->fingerprint($code)])->getId();
    }

    public function testTheListOfIncidentsIsDrawnAndJoinsItsMenuGroup(): void
    {
        $this->signIn('watcher@app.test');

        $html = $this->get('/monitoring/');

        $this->assertResponseIsSuccessful();
        // The active ones: the one closed by a recovery waits under its own filter.
        $this->assertStringContainsString('call_failed', $html);
        $this->assertStringContainsString('app:import:nightly-run', $html);
        $this->assertStringNotContainsString('Answered in 9 s.', $html);
        $this->assertStringContainsString('Answered in 9 s.', $this->get('/monitoring/?status=resolved'));

        $this->assertSame(
            [MonitoringController::ROUTE_INDEX],
            self::getContainer()->get(RouteGroupRegistry::class)->getGroup(MenuItem::class, MonitoringController::MENU_GROUP)
        );
    }

    public function testAnIncidentAboutARemoteTellsWhatThatRemoteWasAnswered(): void
    {
        $this->signIn('admin@app.test');

        $html = $this->get($this->incidentAddress(IncidentSource::remote('kraken'), 'call_failed'));

        $this->assertResponseIsSuccessful();
        $this->assertStringContainsString('HTTP 503 returned by api.kraken.test.', $html);
        $this->assertStringContainsString('What the remote was answered', $html);
        $this->assertStringContainsString('/0/private/Balance', $html);
        // What an error answered is shown as it came, never as markup.
        $this->assertStringContainsString('&lt;h1&gt;Service unavailable&lt;/h1&gt;', $html);
        $this->assertStringContainsString('/remote/traffic/kraken?failed=1', $html);
        // Neither what it was answered well, nor the failure of another remote, nor one of another day.
        $this->assertStringNotContainsString('pair=XBTEUR', $html);
        $this->assertStringNotContainsString('data.ecb.test', $html);
        $this->assertStringNotContainsString('/0/private/Ledgers', $html);
    }

    public function testAnIncidentIsDrawnWithoutTheTrafficWhenItHasNoneOrTheReaderMayNotSeeIt(): void
    {
        // What a task did not do has no request to tell.
        $this->signIn('admin@app.test');
        $html = $this->get($this->incidentAddress(IncidentSource::heartbeat('app:import:nightly-run'), 'late'));
        $this->assertResponseIsSuccessful();
        $this->assertStringContainsString('Not run since yesterday.', $html);
        $this->assertStringNotContainsString('What the remote was answered', $html);

        // Whoever reads the incidents and not the traffic still reads the incident.
        $this->signIn('watcher@app.test');
        $html = $this->get($this->incidentAddress(IncidentSource::remote('kraken'), 'call_failed'));
        $this->assertResponseIsSuccessful();
        $this->assertStringContainsString('HTTP 503 returned by api.kraken.test.', $html);
        $this->assertStringNotContainsString('What the remote was answered', $html);
        $this->assertStringNotContainsString('/0/private/Balance', $html);
    }

    public function testThePageOfARemotesTrafficTellsItsIncidents(): void
    {
        $this->signIn('admin@app.test');

        $html = $this->get('/remote/traffic/kraken');

        $this->assertResponseIsSuccessful();
        // The one still open and the one a recovery closed, each leading to its page.
        $this->assertStringContainsString($this->incidentAddress(IncidentSource::remote('kraken'), 'call_failed'), $html);
        $this->assertStringContainsString($this->incidentAddress(IncidentSource::remote('kraken'), 'slow'), $html);
        $this->assertStringContainsString('Answered in 9 s.', $html);
        // Not those of another remote, nor of a task.
        $this->assertStringNotContainsString('unreadable', $html);
        $this->assertStringNotContainsString('Not run since yesterday.', $html);

        // A remote nothing happened to says so.
        $this->assertStringContainsString('No incident.', $this->get('/remote/traffic/senat'));

        // Whoever reads the traffic and not the incidents still reads the traffic.
        $this->signIn('auditor@app.test');
        $html = $this->get('/remote/traffic/kraken');
        $this->assertResponseIsSuccessful();
        $this->assertStringContainsString('/0/private/Balance', $html);
        $this->assertStringNotContainsString('/monitoring/incidents/', $html);
        $this->assertStringNotContainsString('Answered in 9 s.', $html);
    }

    public function testASectionIsNoPageOfItsOwn(): void
    {
        $this->signIn('admin@app.test');

        $this->client->request('GET', '/monitoring/_sections/remote?key=kraken');
        $this->assertResponseStatusCodeSame(404);
    }

    public function testTheScreensAreClosedToWhoeverLacksTheRole(): void
    {
        $this->client->request('GET', '/monitoring/');
        $this->assertResponseStatusCodeSame(401);

        $this->signIn('auditor@app.test');
        $this->client->request('GET', '/monitoring/');
        $this->assertResponseStatusCodeSame(403);
    }
}

<?php

namespace Wexample\SymfonyMonitoringDs\Tests\Fixtures\App\Service;

use Wexample\SymfonyMonitoring\Service\IncidentRecipientService;

/**
 * Nobody: the fixture app has none of symfony-user's accounts, and the screens
 * alert no one.
 */
class MemberRecipientService extends IncidentRecipientService
{
    public function __construct()
    {
    }

    public function findRecipients(): array
    {
        return [];
    }
}

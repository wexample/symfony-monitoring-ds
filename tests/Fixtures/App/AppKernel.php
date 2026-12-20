<?php

namespace Wexample\SymfonyMonitoringDs\Tests\Fixtures\App;

use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;
use Wexample\SymfonyCharts\WexampleSymfonyChartsBundle;
use Wexample\SymfonyChartsDs\WexampleSymfonyChartsDsBundle;
use Wexample\SymfonyDesignSystem\WexampleSymfonyDesignSystemBundle;
use Wexample\SymfonyLoader\WexampleSymfonyLoaderBundle;
use Wexample\SymfonyMail\WexampleSymfonyMailBundle;
use Wexample\SymfonyMonitoring\WexampleSymfonyMonitoringBundle;
use Wexample\SymfonyMonitoringDs\WexampleSymfonyMonitoringDsBundle;
use Wexample\SymfonyNotification\WexampleSymfonyNotificationBundle;
use Wexample\SymfonyPreference\WexampleSymfonyPreferenceBundle;
use Wexample\SymfonyRemote\WexampleSymfonyRemoteBundle;
use Wexample\SymfonyRemoteTraffic\WexampleSymfonyRemoteTrafficBundle;
use Wexample\SymfonyRemoteTrafficDs\WexampleSymfonyRemoteTrafficDsBundle;
use Wexample\SymfonyRetention\WexampleSymfonyRetentionBundle;
use Wexample\SymfonyRouting\WexampleSymfonyRoutingBundle;
use Wexample\SymfonySecurity\WexampleSymfonySecurityBundle;
use Wexample\SymfonyTemplate\WexampleSymfonyTemplateBundle;
use Wexample\SymfonyTesting\Tests\Fixtures\AbstractFixtureKernel;
use Wexample\SymfonyTranslations\WexampleSymfonyTranslationsBundle;

/**
 * An application watching its remotes: the bundles that draw a page, those
 * that keep the incidents and show them, and — as an application having both
 * would — those that keep the traffic of the remotes and show it.
 */
class AppKernel extends AbstractFixtureKernel
{
    protected function getFixtureDir(): string
    {
        return __DIR__;
    }

    protected function getExtraBundles(): iterable
    {
        return [
            new WexampleSymfonyLoaderBundle(),
            new WexampleSymfonyTranslationsBundle(),
            new WexampleSymfonyRoutingBundle(),
            new WexampleSymfonyTemplateBundle(),
            new WexampleSymfonyPreferenceBundle(),
            new WexampleSymfonyDesignSystemBundle(),
            new WexampleSymfonyMailBundle(),
            new WexampleSymfonyNotificationBundle(),
            new WexampleSymfonyMonitoringBundle(),
            new WexampleSymfonyMonitoringDsBundle(),
            new WexampleSymfonyChartsBundle(),
            new WexampleSymfonyChartsDsBundle(),
            new WexampleSymfonySecurityBundle(),
            new WexampleSymfonyRemoteBundle(),
            new WexampleSymfonyRetentionBundle(),
            new WexampleSymfonyRemoteTrafficBundle(),
            new WexampleSymfonyRemoteTrafficDsBundle(),
        ];
    }

    protected function configuresItsOwnSecurity(): bool
    {
        return true;
    }

    protected function getConfigFiles(): array
    {
        return [__DIR__.'/config/config.yaml'];
    }

    protected function configureRoutes(RoutingConfigurator $routes): void
    {
        parent::configureRoutes($routes);
        $routes->import(__DIR__.'/../../../src/Controller/', 'attribute');
        $routes->import(dirname((new \ReflectionClass(WexampleSymfonyRemoteTrafficDsBundle::class))->getFileName()).'/Controller/', 'attribute');
    }
}

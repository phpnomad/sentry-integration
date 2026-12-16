<?php

namespace PHPNomad\Sentry\Tests\Unit;

use Mockery;
use Mockery\Adapter\Phpunit\MockeryPHPUnitIntegration;
use PHPNomad\Di\Interfaces\CanReset;
use PHPNomad\Sentry\DsnConfiguredHub;
use PHPNomad\Sentry\Interfaces\SentryDsnProvider;
use PHPUnit\Framework\TestCase;
use Sentry\Breadcrumb;
use Sentry\State\Scope;

class DsnConfiguredHubTest extends TestCase
{
    use MockeryPHPUnitIntegration;

    private function makeHub(): DsnConfiguredHub
    {
        $provider = Mockery::mock(SentryDsnProvider::class);
        // A well-formed DSN is enough. Nothing in these tests sends an event.
        $provider->shouldReceive('getDsn')->andReturn('https://public@example.com/1');

        return new DsnConfiguredHub($provider);
    }

    /** @return array<string, mixed> */
    private function snapshot(DsnConfiguredHub $hub): array
    {
        $state = [];
        $hub->configureScope(function (Scope $scope) use (&$state): void {
            $event = \Sentry\Event::createEvent();
            $scope->applyToEvent($event);
            $state = [
                'breadcrumbs' => $event->getBreadcrumbs(),
                'tags' => $event->getTags(),
                'extra' => $event->getExtra(),
                'user' => $event->getUser(),
            ];
        });

        return $state;
    }

    public function test_it_implements_can_reset(): void
    {
        $this->assertInstanceOf(CanReset::class, $this->makeHub());
    }

    public function test_breadcrumbs_from_one_request_are_gone_after_reset(): void
    {
        $hub = $this->makeHub();

        $hub->addBreadcrumb(new Breadcrumb(Breadcrumb::LEVEL_INFO, Breadcrumb::TYPE_DEFAULT, 'log', 'request one'));
        $this->assertCount(1, $this->snapshot($hub)['breadcrumbs']);

        $hub->reset();

        $this->assertSame([], $this->snapshot($hub)['breadcrumbs']);

        $hub->addBreadcrumb(new Breadcrumb(Breadcrumb::LEVEL_INFO, Breadcrumb::TYPE_DEFAULT, 'log', 'request two'));
        $crumbs = $this->snapshot($hub)['breadcrumbs'];
        $this->assertCount(1, $crumbs);
        $this->assertSame('request two', $crumbs[0]->getMessage());
    }

    public function test_reset_clears_tags_user_and_extra(): void
    {
        $hub = $this->makeHub();
        $hub->configureScope(function (Scope $scope): void {
            $scope->setTag('tenant', 'a');
            $scope->setExtra('order', 42);
            $scope->setUser(['id' => 'user-1']);
        });

        $hub->reset();

        $state = $this->snapshot($hub);
        $this->assertSame([], $state['tags']);
        $this->assertSame([], $state['extra']);
        $this->assertNull($state['user']);
    }

    public function test_reset_pops_scopes_a_request_left_pushed(): void
    {
        $hub = $this->makeHub();
        $hub->pushScope();
        $hub->pushScope();
        $hub->configureScope(fn (Scope $scope) => $scope->setTag('leaked', 'yes'));

        $hub->reset();

        $this->assertFalse($hub->popScope(), 'Only the base scope should remain.');
        $this->assertSame([], $this->snapshot($hub)['tags']);
    }

    public function test_reset_keeps_the_client(): void
    {
        $hub = $this->makeHub();
        $client = $hub->getClient();

        $hub->reset();

        $this->assertNotNull($client);
        $this->assertSame($client, $hub->getClient());
    }

    public function test_reset_works_when_no_dsn_is_configured(): void
    {
        $provider = Mockery::mock(SentryDsnProvider::class);
        $provider->shouldReceive('getDsn')->andReturn('');
        $hub = new DsnConfiguredHub($provider);

        $hub->reset();

        $this->addToAssertionCount(1);
    }
}

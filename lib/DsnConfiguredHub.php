<?php

namespace PHPNomad\Sentry;

use PHPNomad\Di\Interfaces\CanReset;
use PHPNomad\Sentry\Interfaces\SentryDsnProvider;
use Sentry\ClientBuilder;
use Sentry\State\Hub;
use Sentry\State\Scope;

class DsnConfiguredHub extends Hub implements CanReset
{
    public function __construct(SentryDsnProvider $dsnProvider)
    {
        $dsn = $dsnProvider->getDsn();

        if (!empty($dsn)) {
            try {
                $client = ClientBuilder::create(['dsn' => $dsn])->getClient();
                parent::__construct($client);
            } catch (\Throwable) {
                parent::__construct();
            }
        } else {
            parent::__construct();
        }
    }

    /**
     * Clears what the hub learned during one request, so the next request in
     * a long-running worker starts clean.
     *
     * The hub keeps one scope for the life of the process. Every log below
     * the capture threshold adds a breadcrumb to it, and the scope also holds
     * tags, user, extra data and contexts. This pops any scope a request
     * pushed and forgot to pop, then clears the base scope. The client, its
     * options and the DSN stay.
     */
    public function reset(): void
    {
        while ($this->popScope()) {
            // Drop every scope above the base scope.
        }

        $this->configureScope(static function (Scope $scope): void {
            $scope->clear();
        });
    }
}

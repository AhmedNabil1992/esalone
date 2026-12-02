<?php

declare(strict_types=1);

namespace Tests\Feature\Tenant;

use Tests\TestCase;

final class TenancyIsolationConfigTest extends TestCase
{
    public function test_tenancy_config_uses_isolated_salone_prefixes_and_central_domains(): void
    {
        self::assertSame('salone_', config('tenancy.database.prefix'));
        self::assertSame('salone_tenant_', config('tenancy.cache.tag_base'));
        self::assertSame('salone_tenant_', config('tenancy.filesystem.suffix_base'));
        self::assertSame('salone_tenant_', config('tenancy.redis.prefix_base'));
        self::assertSame(3, config('tenancy.expiration_grace_days'));

        $expectedHost = parse_url((string) config('app.url'), PHP_URL_HOST);
        self::assertSame($expectedHost, config('tenancy.central_domains.0'));
    }
}

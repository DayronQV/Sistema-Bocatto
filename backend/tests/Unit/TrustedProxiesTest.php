<?php

namespace Tests\Unit;

use App\Http\TrustedProxies;
use PHPUnit\Framework\TestCase;

class TrustedProxiesTest extends TestCase
{
    public function test_empty_value_trusts_no_proxy(): void
    {
        $this->assertNull(TrustedProxies::resolve(null));
        $this->assertNull(TrustedProxies::resolve('  '));
    }

    public function test_wildcard_is_kept_for_development(): void
    {
        $this->assertSame('*', TrustedProxies::resolve('*'));
    }

    public function test_cloudflare_keyword_expands_to_published_ranges(): void
    {
        $proxies = TrustedProxies::resolve('cloudflare');

        $this->assertSame(TrustedProxies::CLOUDFLARE, $proxies);
        $this->assertContains('173.245.48.0/20', $proxies);
        $this->assertNotContains('*', $proxies);
    }

    public function test_list_mixes_addresses_and_cloudflare_without_duplicates(): void
    {
        $proxies = TrustedProxies::resolve('10.0.0.1, cloudflare ,10.0.0.1');

        $this->assertSame('10.0.0.1', $proxies[0]);
        $this->assertSame(1, count(array_keys($proxies, '10.0.0.1', true)));
        $this->assertContains('2606:4700::/32', $proxies);
    }
}

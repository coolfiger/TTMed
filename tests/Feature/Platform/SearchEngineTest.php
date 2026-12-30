<?php

namespace Tests\Feature\Platform;

use Tests\TestCase;

/** The platform admin and centre pages must never be indexed by search engines. */
class SearchEngineTest extends TestCase
{
    public function test_platform_pages_tell_search_engines_not_to_index_them(): void
    {
        $res = $this->get('http://platform.ttmed.app/platform/login');
        $res->assertOk();
        $this->assertSame('noindex, nofollow, noarchive, nosnippet', $res->headers->get('X-Robots-Tag'));
        $res->assertSee('<meta name="robots" content="noindex, nofollow">', false);

        $this->assertSame('noindex, nofollow, noarchive, nosnippet', $this->get('http://platform.ttmed.app/signup/config')->headers->get('X-Robots-Tag'));
        $this->assertSame('noindex, nofollow, noarchive, nosnippet', $this->get('http://platform.ttmed.app/no-such-page')->headers->get('X-Robots-Tag'));
    }
}

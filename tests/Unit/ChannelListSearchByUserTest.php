<?php

namespace Tests\Unit;

use Modules\ChattingModule\Entities\ChannelList;
use Tests\TestCase;

class ChannelListSearchByUserTest extends TestCase
{
    public function test_sentence_search_keeps_only_three_meaningful_tokens(): void
    {
        $normalized = ChannelList::normalizeChatSearch('Assalamualy kum if u have any work today then inform me');

        $this->assertSame('Assalamualy kum if u have any work today then inform me', $normalized['phrase']);
        $this->assertSame(['Assalamualy', 'kum', 'have'], $normalized['tokens']);
    }

    public function test_short_or_empty_search_is_ignored(): void
    {
        $this->assertSame(['phrase' => '', 'tokens' => []], ChannelList::normalizeChatSearch('   '));
        $this->assertSame(['phrase' => 'u if', 'tokens' => []], ChannelList::normalizeChatSearch(['u', 'if']));
    }

    public function test_search_sql_uses_one_user_exists_instead_of_one_per_word(): void
    {
        $sql = ChannelList::query()
            ->searchByUser(
                ['customer', 'serviceman'],
                'Assalamualy kum if u have any work today then inform me',
                ['first_name', 'last_name']
            )
            ->toSql();

        $this->assertSame(2, substr_count(strtolower($sql), 'exists'));
        $this->assertStringNotContainsString('%u%', $sql);
        $this->assertStringNotContainsString('%if%', $sql);
        $this->assertStringNotContainsString('%me%', $sql);
        $this->assertStringContainsString('first_name', $sql);
        $this->assertStringContainsString('last_name', $sql);
    }

    public function test_provider_search_also_matches_company_name(): void
    {
        $sql = ChannelList::query()
            ->searchByUser(['provider', 'serviceman'], 'Valley Clean', ['first_name', 'last_name'])
            ->toSql();

        $this->assertStringContainsString('company_name', $sql);
        $this->assertStringContainsString('contact_person_name', $sql);
        $this->assertSame(5, substr_count(strtolower($sql), 'exists'));
    }
}

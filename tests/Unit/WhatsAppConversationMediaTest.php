<?php

namespace Tests\Unit;

use Illuminate\Support\Facades\Storage;
use Modules\WhatsAppModule\Support\SocialInboxChannel;
use Modules\WhatsAppModule\Support\WhatsAppConversationMedia;
use Tests\TestCase;

class WhatsAppConversationMediaTest extends TestCase
{
    public function test_voice_notes_keep_ogg_extension_instead_of_mp3(): void
    {
        $ogg = "OggS\x00\x02".str_repeat("\0", 20);

        $this->assertSame('ogg', WhatsAppConversationMedia::extensionFromMimeAndBytes('audio/ogg; codecs=opus', $ogg));
        $this->assertSame('audio/ogg', WhatsAppConversationMedia::mimeFor('whatsapp_attachments/in_1.mp3', $ogg));
    }

    public function test_jpeg_bytes_are_detected(): void
    {
        $jpeg = "\xFF\xD8\xFF\xE0".str_repeat('a', 12);

        $this->assertSame('jpg', WhatsAppConversationMedia::extensionFromMimeAndBytes('image/jpeg', $jpeg));
        $this->assertSame('image/jpeg', WhatsAppConversationMedia::mimeFor('whatsapp_attachments/in_1.jpg', $jpeg));
    }

    public function test_allowed_paths_reject_traversal(): void
    {
        $this->assertTrue(WhatsAppConversationMedia::isAllowedPath('whatsapp_attachments/in_123.jpg'));
        $this->assertTrue(WhatsAppConversationMedia::isAllowedPath('social_inbox_attachments/instagram/abcd-ef.png'));
        $this->assertFalse(WhatsAppConversationMedia::isAllowedPath('../whatsapp_attachments/in_123.jpg'));
        $this->assertFalse(WhatsAppConversationMedia::isAllowedPath('provider/logo/x.png'));
    }

    public function test_local_put_and_contents_round_trip(): void
    {
        Storage::fake('public');
        $path = 'whatsapp_attachments/in_roundtrip.jpg';
        $jpeg = "\xFF\xD8\xFF\xE0".str_repeat('b', 24);

        $this->assertTrue(WhatsAppConversationMedia::put($path, $jpeg, 'image/jpeg'));
        $this->assertSame($jpeg, WhatsAppConversationMedia::contents($path));
    }

    public function test_media_url_uses_admin_stream_route(): void
    {
        SocialInboxChannel::setOverride(SocialInboxChannel::WHATSAPP);
        $url = WhatsAppConversationMedia::url('whatsapp_attachments/in_123.jpg');
        SocialInboxChannel::setOverride(null);

        $this->assertNotNull($url);
        $this->assertStringContainsString('/admin/social-inbox/whatsapp/conversations/chat/media', $url);
        $this->assertStringContainsString('path=whatsapp_attachments', $url);
        $this->assertStringNotContainsString('/public/storage/', $url);
    }
}

<?php

namespace Tests\Feature;

use App\Mail\NewsletterMail;
use App\Models\Mailing;
use App\Models\MailingRecipient;
use App\Models\Post;
use App\Models\Subscriber;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class NewsletterTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        config(['newsletter.email_delay' => 0, 'newsletter.daily_email_limit' => 400]);
        Cache::flush();

        DB::table('roles')->insert([['id' => 1, 'name' => 'author'], ['id' => 2, 'name' => 'admin']]);
        $this->admin = $this->makeUser(User::ROLE_ADMIN, 'admin@example.test');
    }

    private function makeUser(int $role, string $email): User
    {
        $user = new User();
        $user->forceFill([
            'firstname' => 'Ada', 'lastname' => 'Admin', 'gender' => 'female', 'email' => $email,
            'password' => bcrypt('secret'), 'role_id' => $role, 'email_verified_at' => now(),
        ])->save();

        return $user;
    }

    private function subscribers(int $n): array
    {
        $ids = [];
        for ($i = 1; $i <= $n; $i++) {
            $s = new Subscriber();
            $s->email = "reader{$i}@example.test";
            $s->save();
            $ids[] = $s->id;
        }

        return $ids;
    }

    private function makePost(): Post
    {
        $categoryId = DB::table('categories')->insertGetId(['name' => 'Research', 'slug' => 'research']);
        $post = new Post();
        $post->forceFill([
            'slug' => 'shelf-life-of-dried-mango', 'date' => '30th September 2026',
            'title' => 'Shelf life of dried mango', 'author' => 'Kamga Nde M.* | Epee Willie A.',
            'abstract' => '<p>Dried mango slices were stored for <b>six</b> months & analysed.</p>',
            'practical' => '-', 'keywords' => 'mango', 'volume' => '9', 'issue' => '4',
            'doi' => '10.36400/J.Food.Stab.9.4.2026-011', 'image' => 'images/posts/x.png', 'pdf' => 'pdfs/posts/x.pdf',
            'category_id' => $categoryId, 'user_id' => $this->admin->id,
        ])->save();

        return $post;
    }

    private function mailing(array $overrides = []): Mailing
    {
        return Mailing::create(array_merge([
            'subject' => 'Call for papers', 'title' => 'Special issue on food safety',
            'message' => '<p>Submit by <a href="https://foodstability.com/authors-guide">1 March</a>.</p><script>alert(1)</script><img src="data:image/png;base64,AAAA">',
            'status' => 'draft', 'sent_count' => 0, 'created_by' => $this->admin->id,
        ], $overrides));
    }

    public function test_endpoints_require_an_admin(): void
    {
        $this->getJson('api/mailings')->assertStatus(401);

        Sanctum::actingAs($this->makeUser(User::ROLE_AUTHOR, 'author@example.test'));
        $this->getJson('api/mailings')->assertStatus(422)->assertJson(['message' => 'Unauthorized action']);
        $this->postJson('api/posts/1/send-to-subscribers', ['subscriber_ids' => '1'])->assertStatus(422);
    }

    public function test_mailing_crud_and_validation(): void
    {
        Sanctum::actingAs($this->admin);

        $this->postJson('api/mailings', ['subject' => 'Hi', 'title' => 'T', 'message' => '<p><br></p>'])
            ->assertStatus(422);

        $id = $this->postJson('api/mailings', ['subject' => 'Hi', 'title' => 'T', 'message' => '<p>Hello</p>'])
            ->assertStatus(201)->assertJsonPath('data.status', 'draft')->json('data.id');

        $this->putJson("api/mailings/{$id}", ['subject' => 'Hi 2', 'title' => 'T', 'message' => '<p>Hello</p>', 'image_url' => 'https://x.test/a.jpg'])
            ->assertOk()->assertJsonPath('data.subject', 'Hi 2');

        $this->getJson('api/mailings')->assertOk()->assertJsonCount(1, 'data');
        $this->deleteJson("api/mailings/{$id}")->assertOk();
        $this->assertDatabaseCount('mailings', 0);
    }

    public function test_sending_a_mailing_tracks_recipients_and_never_duplicates(): void
    {
        Mail::fake();
        Sanctum::actingAs($this->admin);
        $ids = $this->subscribers(3);
        $mailing = $this->mailing();

        $this->postJson("api/mailings/{$mailing->id}/send-to-subscribers", ['subscriber_ids' => implode(',', [$ids[0], $ids[1]])])
            ->assertOk()->assertJsonPath('data.sent', 2)->assertJsonPath('data.failed', 0)
            ->assertJsonPath('data.quota.sent', 2)->assertJsonPath('data.mailing.status', 'sent');

        Mail::assertSent(NewsletterMail::class, 2);

        // Re-sending the same chunk plus a new subscriber only emails the new one.
        $this->postJson("api/mailings/{$mailing->id}/send-to-subscribers", ['subscriber_ids' => $ids])
            ->assertOk()->assertJsonPath('data.sent', 1)->assertJsonPath('data.skipped_already_sent', 2);
        Mail::assertSent(NewsletterMail::class, 3);

        // Everything sent: an empty batch, not an error.
        $this->postJson("api/mailings/{$mailing->id}/send-to-subscribers", ['subscriber_ids' => $ids])
            ->assertOk()->assertJsonPath('data.sent', 0);

        $recipients = $this->getJson("api/mailings/{$mailing->id}/recipients")->assertOk()->json('data');
        $this->assertCount(3, $recipients);
        $this->assertTrue(collect($recipients)->every(fn ($r) => $r['sent'] === true && $r['sent_at']));
        $this->assertSame(3, $mailing->fresh()->sent_count);

        // Sent mailings are a record: no edit, no delete.
        $this->putJson("api/mailings/{$mailing->id}", ['subject' => 'x', 'title' => 'x', 'message' => '<p>x</p>'])->assertStatus(422);
        $this->deleteJson("api/mailings/{$mailing->id}")->assertStatus(422);
    }

    public function test_mailing_email_is_rendered_safely_with_unsubscribe_link(): void
    {
        Mail::fake();
        Sanctum::actingAs($this->admin);
        [$id] = $this->subscribers(1);
        $mailing = $this->mailing();

        $this->postJson("api/mailings/{$mailing->id}/send-to-subscribers", ['subscriber_ids' => [$id]])->assertOk();

        $token = Subscriber::find($id)->unsubscribe_token;
        $this->assertSame(64, strlen($token));

        Mail::assertSent(NewsletterMail::class, function (NewsletterMail $mail) use ($token) {
            $html = view('emails.newsletter', ['d' => $mail->data])->render();
            view('emails.newsletter-text', ['d' => $mail->data])->render();
            $this->assertStringContainsString('Special issue on food safety', $html);
            $this->assertStringContainsString('href="https://foodstability.com/authors-guide"', $html);
            $this->assertStringNotContainsString('<script', $html);
            $this->assertStringNotContainsString('data:image', $html);
            $this->assertStringContainsString('/unsubscribe/' . $token, $html);
            return $mail->hasTo('reader1@example.test') && $mail->data['subject'] === 'Call for papers';
        });
    }

    public function test_sending_a_post_builds_the_article_email(): void
    {
        Mail::fake();
        Sanctum::actingAs($this->admin);
        $ids = $this->subscribers(2);
        $post = $this->makePost();

        $this->getJson("api/posts/{$post->id}/recipients")->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.sent', false);

        $this->postJson("api/posts/{$post->id}/send-to-subscribers", ['subscriber_ids' => implode(',', $ids)])
            ->assertOk()->assertJsonPath('data.sent', 2)->assertJsonPath('data.sent_count', 2);

        Mail::assertSent(NewsletterMail::class, function (NewsletterMail $mail) {
            $d = $mail->data;
            $this->assertSame('New article: Shelf life of dried mango', $d['subject']);
            $this->assertSame('Kamga Nde M., Epee Willie A.', $d['authors']);
            $this->assertSame('https://foodstability.com/abstract/shelf-life-of-dried-mango', $d['cta_url']);
            $this->assertSame('https://doi.org/10.36400/J.Food.Stab.9.4.2026-011', $d['doi_url']);
            $this->assertStringEndsWith('/storage/images/posts/x.png', $d['image_url']);
            $this->assertSame('Dried mango slices were stored for six months & analysed.', $d['excerpt']);
            $html = view('emails.newsletter', ['d' => $mail->data])->render();
            view('emails.newsletter-text', ['d' => $mail->data])->render();
            $this->assertStringContainsString('Read the article', $html);
            $this->assertStringContainsString('Volume 9 · Issue 4 · 30th September 2026', $html);
            return true;
        });

        // Deleting the post removes its tracking rows.
        $this->deleteJson("api/posts/{$post->id}")->assertOk();
        $this->assertDatabaseMissing('mailing_recipients', ['content_type' => 'post', 'content_id' => $post->id]);
    }

    public function test_daily_quota_caps_sending_and_can_be_reset(): void
    {
        Mail::fake();
        config(['newsletter.daily_email_limit' => 2]);
        Sanctum::actingAs($this->admin);
        $ids = $this->subscribers(3);
        $mailing = $this->mailing();

        $this->postJson("api/mailings/{$mailing->id}/send-to-subscribers", ['subscriber_ids' => $ids])
            ->assertOk()->assertJsonPath('data.sent', 2)->assertJsonPath('data.quota_exhausted', true)
            ->assertJsonPath('data.quota.remaining', 0);

        $this->postJson("api/mailings/{$mailing->id}/send-to-subscribers", ['subscriber_ids' => $ids])
            ->assertStatus(429);

        $this->getJson('api/newsletter/daily-quota')->assertOk()->assertJsonPath('data.sent', 2)->assertJsonPath('data.limit', 2);
        $this->postJson('api/newsletter/reset-daily-quota')->assertOk()->assertJsonPath('data.remaining', 2);

        $this->postJson("api/mailings/{$mailing->id}/send-to-subscribers", ['subscriber_ids' => $ids])
            ->assertOk()->assertJsonPath('data.sent', 1);
    }

    public function test_failed_sends_are_reported_and_can_be_retried(): void
    {
        Sanctum::actingAs($this->admin);
        [$id] = $this->subscribers(1);
        $mailing = $this->mailing();

        Mail::shouldReceive('to')->once()->andThrow(new \RuntimeException('Expected response code 250 but got code "550", with message "550 5.1.1 The email account that you tried to reach does not exist."'));
        Mail::shouldReceive('getSwiftMailer')->andThrow(new \RuntimeException('n/a'));

        $this->postJson("api/mailings/{$mailing->id}/send-to-subscribers", ['subscriber_ids' => [$id]])
            ->assertOk()->assertJsonPath('data.sent', 0)->assertJsonPath('data.failed', 1)
            ->assertJsonPath('data.quota.sent', 0);

        $row = $this->getJson("api/mailings/{$mailing->id}/recipients")->json('data.0');
        $this->assertFalse($row['sent']);
        $this->assertStringContainsString('does not exist', $row['error']);
        $this->assertSame('draft', $mailing->fresh()->status);
    }

    public function test_rejected_smtp_login_stops_at_once_without_marking_subscribers(): void
    {
        Sanctum::actingAs($this->admin);
        $ids = $this->subscribers(3);
        $post = $this->makePost();

        Mail::shouldReceive('to')->once()->andThrow(new \RuntimeException('Failed to authenticate on SMTP server with username "j.food.stability@gmail.com" using 3 possible authenticators. Authenticator LOGIN returned Expected response code 250 but got an empty response.'));
        Mail::shouldReceive('getSwiftMailer')->andThrow(new \RuntimeException('n/a'));

        $this->postJson("api/posts/{$post->id}/send-to-subscribers", ['subscriber_ids' => $ids])
            ->assertStatus(503)
            ->assertJson(['status' => 'error'])
            ->assertJsonFragment(['message' => 'Nothing was sent: the email account (' . config('mail.mailers.smtp.username') . ') rejected the login. Its Gmail app password is no longer valid — create a new app password and update MAIL_PASSWORD on the server.']);

        $this->assertDatabaseCount('mailing_recipients', 0);
    }

    public function test_gmail_daily_limit_error_stops_the_batch(): void
    {
        Sanctum::actingAs($this->admin);
        $ids = $this->subscribers(3);
        $mailing = $this->mailing();

        Mail::shouldReceive('to')->once()->andThrow(new \RuntimeException('Expected response code 250 but got code "550", with message "550 5.4.5 Daily user sending limit exceeded."'));
        Mail::shouldReceive('getSwiftMailer')->andThrow(new \RuntimeException('n/a'));

        $this->postJson("api/mailings/{$mailing->id}/send-to-subscribers", ['subscriber_ids' => $ids])
            ->assertOk()->assertJsonPath('data.failed', 1)->assertJsonPath('data.quota_exhausted', true)
            ->assertJsonPath('data.quota.remaining', 0);
    }

    public function test_unsubscribe_link_confirms_on_get_and_removes_on_post(): void
    {
        Mail::fake();
        [$id] = $this->subscribers(1);
        $subscriber = Subscriber::find($id);
        $token = $subscriber->unsubscribeToken();
        MailingRecipient::create(['content_type' => 'mailing', 'content_id' => 1, 'subscriber_id' => $id, 'sent' => true]);

        $this->get("unsubscribe/{$token}")->assertOk()->assertSee('Unsubscribe from the newsletter?')->assertSee('re•••••@example.test');
        $this->assertDatabaseHas('subscribers', ['id' => $id]);

        // One-click POST from a mail client: no session, no CSRF token.
        $this->post("unsubscribe/{$token}", ['List-Unsubscribe' => 'One-Click'])->assertOk()->assertSee('You have been unsubscribed');
        $this->assertDatabaseMissing('subscribers', ['id' => $id]);
        $this->assertDatabaseCount('mailing_recipients', 0);

        $this->get("unsubscribe/{$token}")->assertOk()->assertSee('Already unsubscribed');
        $this->get('unsubscribe/not-a-token')->assertOk()->assertSee('Already unsubscribed');
    }

    public function test_subscriber_list_does_not_expose_tokens(): void
    {
        Sanctum::actingAs($this->admin);
        [$id] = $this->subscribers(1);
        Subscriber::find($id)->unsubscribeToken();

        $row = $this->getJson('api/subscribers')->assertOk()->json('data.0');
        $this->assertArrayNotHasKey('unsubscribe_token', $row);
    }

    public function test_mailing_image_upload_is_resized_and_returns_an_absolute_url(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');
        Sanctum::actingAs($this->admin);

        $res = $this->post('api/mailings/images', ['upload' => \Illuminate\Http\UploadedFile::fake()->image('photo.webp', 2400, 1200)], ['Accept' => 'application/json'])
            ->assertStatus(201)->json('data');

        $this->assertSame(1200, $res['width']);
        $this->assertSame(600, $res['height']);
        $this->assertStringEndsWith('.jpg', $res['path']);
        $this->assertSame(rtrim(config('app.url'), '/') . '/storage/' . $res['path'], $res['url']);
        \Illuminate\Support\Facades\Storage::disk('public')->assertExists($res['path']);

        $this->post('api/mailings/images', ['upload' => \Illuminate\Http\UploadedFile::fake()->create('doc.pdf', 10, 'application/pdf')], ['Accept' => 'application/json'])
            ->assertStatus(422);
    }
}

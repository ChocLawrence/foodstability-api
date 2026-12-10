<?php

namespace App\Services;

use App\Exceptions\MailAccountException;
use App\Mail\NewsletterMail;
use App\Models\Mailing;
use App\Models\MailingRecipient;
use App\Models\Post;
use App\Models\Subscriber;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * Newsletter sending for the console: new articles (posts) and custom
 * mailings, sent to subscribers in small synchronous batches.
 *
 * The console sends a selection in chunks (one HTTP request per chunk) and
 * shows live progress, so nothing runs "in the background" where it could die
 * silently. Each (content, subscriber) send is tracked in mailing_recipients:
 * a subscriber who already received an item is always skipped, so retries and
 * resumed sends never produce duplicates.
 *
 * A shared daily counter (posts + mailings) keeps bulk sends under the Gmail
 * SMTP account's daily limit (config newsletter.daily_email_limit).
 */
class NewsletterEmailService
{
    /** @var int */
    private $dailyLimit;

    /** @var string */
    private $timezone;

    public function __construct()
    {
        $this->dailyLimit = max(0, (int) config('newsletter.daily_email_limit', 400));
        $this->timezone = config('newsletter.timezone', 'Africa/Douala');
    }

    // ---------------------------------------------------------------------
    // Recipients
    // ---------------------------------------------------------------------

    /**
     * Every subscriber with this item's send status, for the recipients modal.
     */
    public function recipientsFor(string $contentType, int $contentId): array
    {
        $tracking = MailingRecipient::where('content_type', $contentType)
            ->where('content_id', $contentId)
            ->get()
            ->keyBy('subscriber_id');

        return Subscriber::orderByRaw('created_at IS NULL, created_at DESC')->orderByDesc('id')->get()
            ->map(function (Subscriber $subscriber) use ($tracking) {
                $row = $tracking->get($subscriber->id);
                $sent = $row ? (bool) $row->sent : false;

                return [
                    'subscriber_id' => $subscriber->id,
                    'email' => $subscriber->email,
                    'subscribed_at' => optional($subscriber->created_at)->toJSON(),
                    'sent' => $sent,
                    'sent_at' => $row && $row->sent_at ? $row->sent_at->toJSON() : null,
                    // Last failure reason, only while it has not been delivered since.
                    'error' => $row && !$sent ? $row->error : null,
                ];
            })
            ->values()
            ->all();
    }

    public function sentCount(string $contentType, int $contentId): int
    {
        return MailingRecipient::where('content_type', $contentType)
            ->where('content_id', $contentId)
            ->where('sent', true)
            ->count();
    }

    /**
     * Parse the "subscriber_ids" request value: a comma-separated string or an array.
     */
    public function parseSubscriberIds($value): array
    {
        if (is_string($value)) {
            $value = explode(',', $value);
        }
        if (!is_array($value)) {
            return [];
        }

        return array_values(array_unique(array_filter(array_map('intval', $value), function ($id) {
            return $id > 0;
        })));
    }

    // ---------------------------------------------------------------------
    // Sending
    // ---------------------------------------------------------------------

    /**
     * Synchronously send one small batch of an item to the given subscribers.
     *
     * @param string $contentType MailingRecipient::TYPE_MAILING | TYPE_POST
     * @param int $contentId
     * @param array $subscriberIds chunk of subscriber ids; already-sent ones are skipped
     * @param array $content view model from contentForMailing() / contentForPost()
     */
    public function sendBatch(string $contentType, int $contentId, array $subscriberIds, array $content): array
    {
        @set_time_limit(300);

        $maxPerRequest = (int) config('newsletter.max_per_request', 10);
        $delay = (int) config('newsletter.email_delay', 150000);

        $alreadySent = MailingRecipient::where('content_type', $contentType)
            ->where('content_id', $contentId)
            ->where('sent', true)
            ->whereIn('subscriber_id', $subscriberIds)
            ->pluck('subscriber_id')
            ->all();

        $subscribers = Subscriber::whereIn('id', $subscriberIds)
            ->whereNotIn('id', $alreadySent)
            ->orderBy('id')
            ->limit($maxPerRequest)
            ->get();

        $results = [];
        $sent = 0;
        $failed = 0;
        $quotaExhausted = false;

        foreach ($subscribers as $i => $subscriber) {
            if ($this->remainingToday() <= 0) {
                $quotaExhausted = true;
                break;
            }

            if ($i > 0 && $delay > 0) {
                usleep($delay);
            }

            $error = null;
            try {
                Mail::to($subscriber->email)->send(new NewsletterMail(array_merge($content, [
                    'unsubscribe_url' => $subscriber->unsubscribeUrl(),
                ])));
                $ok = true;
            } catch (\Throwable $e) {
                $ok = false;
                $error = Str::limit(trim(preg_replace('/\s+/', ' ', $e->getMessage())), 480);
                $this->resetMailTransport();

                if ($this->isAccountError($e->getMessage())) {
                    // Not this subscriber's fault: nothing can be sent until
                    // the mail account is fixed. Record nothing, stop the batch.
                    Log::error("Newsletter {$contentType} #{$contentId}: mail account unusable: {$error}");
                    throw new MailAccountException($this->accountErrorMessage($e->getMessage()), 0, $e);
                }

                Log::warning("Newsletter {$contentType} #{$contentId} to subscriber #{$subscriber->id} failed: {$error}");

                if ($this->isProviderQuotaError($e->getMessage())) {
                    // Gmail refuses everything for the rest of the day: stop
                    // here and make the console show the quota as used up.
                    $quotaExhausted = true;
                    $this->markQuotaExhausted();
                }
            }

            MailingRecipient::updateOrCreate(
                ['content_type' => $contentType, 'content_id' => $contentId, 'subscriber_id' => $subscriber->id],
                ['sent' => $ok, 'sent_at' => $ok ? Carbon::now() : null, 'error' => $error]
            );

            if ($ok) {
                $sent++;
                $this->incrementDailyCount();
            } else {
                $failed++;
            }

            $results[] = [
                'subscriber_id' => $subscriber->id,
                'email' => $subscriber->email,
                'success' => $ok,
                'error' => $error,
            ];

            if ($quotaExhausted) {
                break;
            }
        }

        Log::info("Newsletter {$contentType} #{$contentId} batch: {$sent} sent, {$failed} failed"
            . ($quotaExhausted ? ' (daily quota exhausted)' : ''));

        return [
            'sent' => $sent,
            'failed' => $failed,
            'skipped_already_sent' => count($alreadySent),
            'results' => $results,
            'quota_exhausted' => $quotaExhausted,
            'quota' => $this->quotaSnapshot(),
        ];
    }

    /**
     * Response for a chunk whose subscribers have all received the item already
     * (not an error: the console just moves on to its next chunk).
     */
    public function emptyBatch(int $skipped): array
    {
        return [
            'sent' => 0,
            'failed' => 0,
            'skipped_already_sent' => $skipped,
            'results' => [],
            'quota_exhausted' => false,
            'quota' => $this->quotaSnapshot(),
        ];
    }

    private function resetMailTransport(): void
    {
        // A failed SMTP conversation can leave the connection unusable; force a
        // fresh connection for the next email.
        try {
            Mail::getSwiftMailer()->getTransport()->stop();
        } catch (\Throwable $e) {
            // Nothing to reset.
        }
    }

    /** Errors that mean the mail account/server is unusable, not the recipient. */
    private function isAccountError(string $message): bool
    {
        return (bool) preg_match('/Failed to authenticate|5\.7\.8|BadCredentials|Username and Password not accepted|Connection could not be established|Connection refused|timed out/i', $message);
    }

    private function accountErrorMessage(string $message): string
    {
        if (preg_match('/Failed to authenticate|5\.7\.8|BadCredentials|Username and Password not accepted/i', $message)) {
            $user = config('mail.mailers.smtp.username');
            return "Nothing was sent: the email account ({$user}) rejected the login. "
                . 'Its Gmail app password is no longer valid — create a new app password and update MAIL_PASSWORD on the server.';
        }

        return 'Nothing was sent: the mail server could not be reached (' . Str::limit($message, 160) . '). Try again shortly.';
    }

    private function isProviderQuotaError(string $message): bool
    {
        // Gmail: "550 5.4.5 Daily user sending limit exceeded" / "quota exceeded".
        return (bool) preg_match('/5\.4\.5|sending (quota|limit) exceeded|daily user sending/i', $message);
    }

    // ---------------------------------------------------------------------
    // Content
    // ---------------------------------------------------------------------

    public function contentForMailing(Mailing $mailing): array
    {
        return [
            'kind' => 'mailing',
            'subject' => $mailing->subject,
            'title' => $mailing->title,
            'preheader' => Str::limit(trim(html_entity_decode(strip_tags($this->blockText($mailing->message)), ENT_QUOTES | ENT_HTML5, 'UTF-8')), 140),
            'image_url' => $this->absoluteUrl($mailing->image_url),
            'body_html' => $this->emailSafeRichText($mailing->message),
            'body_text' => $this->htmlToText($mailing->message),
        ] + $this->brand();
    }

    public function contentForPost(Post $post): array
    {
        $web = config('newsletter.web_url');
        $abstract = trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags((string) $post->abstract), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        $authors = $this->formatAuthors($post->author);
        $doi = trim((string) $post->doi);

        $meta = array_values(array_filter([
            $post->volume ? 'Volume ' . $post->volume : null,
            $post->issue ? 'Issue ' . $post->issue : null,
            $post->date ?: null,
        ]));

        return [
            'kind' => 'post',
            'subject' => 'New article: ' . Str::limit(trim(preg_replace('/\s+/', ' ', strip_tags((string) $post->title))), 150),
            'title' => trim(preg_replace('/\s+/', ' ', strip_tags((string) $post->title))),
            'preheader' => Str::limit($abstract, 140),
            'eyebrow' => 'New article',
            'meta' => implode(' · ', $meta),
            'authors' => $authors,
            'excerpt' => $this->excerpt($abstract, 600),
            'image_url' => $this->storageUrl($post->image),
            'doi' => $doi,
            'doi_url' => $doi !== '' ? 'https://doi.org/' . ltrim(preg_replace('#^https?://(dx\.)?doi\.org/#i', '', $doi), '/') : null,
            'cta_url' => $web . '/abstract/' . rawurlencode($post->slug),
            'cta_label' => 'Read the article',
            'pdf_url' => $post->pdf ? $web . '/pdf/' . rawurlencode($post->slug) : null,
        ] + $this->brand();
    }

    /** Shorten on a word boundary. */
    private function excerpt(string $text, int $max): string
    {
        if (mb_strlen($text) <= $max) {
            return $text;
        }
        $cut = mb_substr($text, 0, $max);
        $space = mb_strrpos($cut, ' ');

        return rtrim($space !== false && $space > $max * 0.6 ? mb_substr($cut, 0, $space) : $cut, " \t,.;:-") . '…';
    }

    private function brand(): array
    {
        return [
            'brand_name' => config('newsletter.brand.name', 'Journal of Food Stability'),
            'logo_url' => config('newsletter.brand.logo_url'),
            'web_url' => config('newsletter.web_url'),
            'contact_email' => config('newsletter.brand.contact_email'),
        ];
    }

    /** "Kamga Nde M.* | Epee Willie A." -> "Kamga Nde M., Epee Willie A." */
    private function formatAuthors(?string $authors): string
    {
        $parts = array_filter(array_map(function ($a) {
            return trim(str_replace('*', '', $a));
        }, preg_split('/\s*[|;]\s*/', (string) $authors)));

        return implode(', ', $parts);
    }

    /** Absolute URL for a post's stored image; null for empty or inline base64 images. */
    private function storageUrl(?string $path): ?string
    {
        $path = trim((string) $path);
        if ($path === '' || Str::startsWith($path, 'data:')) {
            return null;
        }
        if (preg_match('#^https?://#i', $path)) {
            return $path;
        }

        return rtrim(config('app.url'), '/') . '/storage/' . preg_replace('#^/?(storage/)?#', '', $path);
    }

    private function absoluteUrl(?string $url): ?string
    {
        $url = trim((string) $url);
        if ($url === '') {
            return null;
        }

        return preg_match('#^https?://#i', $url) ? $url : $this->storageUrl($url);
    }

    /**
     * Make rich text from the console editor safe and consistent in mail
     * clients (Gmail, Outlook, Apple Mail): drops active content, makes image
     * URLs absolute with inline fluid styles, keeps links absolute.
     */
    public function emailSafeRichText(?string $html): string
    {
        $html = (string) $html;
        if (trim($html) === '') {
            return '';
        }

        $doc = new \DOMDocument('1.0', 'UTF-8');
        $prev = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8"><div id="__root">' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);

        $xpath = new \DOMXPath($doc);

        foreach (iterator_to_array($xpath->query('//script|//style|//iframe|//object|//embed|//form|//input|//button|//textarea|//select|//meta|//link|//base')) as $node) {
            $node->parentNode->removeChild($node);
        }

        foreach (iterator_to_array($xpath->query('//*')) as $el) {
            foreach (iterator_to_array($el->attributes) as $attr) {
                $name = strtolower($attr->name);
                $value = trim($attr->value);
                if (Str::startsWith($name, 'on')
                    || (in_array($name, ['href', 'src'], true) && preg_match('/^\s*(javascript|vbscript):/i', $value))) {
                    $el->removeAttribute($attr->name);
                }
            }
        }

        foreach (iterator_to_array($doc->getElementsByTagName('img')) as $img) {
            $src = trim($img->getAttribute('src'));
            if ($src === '' || Str::startsWith($src, 'data:')) {
                // Inline base64 images are blocked by Gmail/Outlook.
                $img->parentNode->removeChild($img);
                continue;
            }
            $img->setAttribute('src', $this->absoluteUrl($src));
            if (!$img->hasAttribute('alt')) {
                $img->setAttribute('alt', '');
            }
            $w = (int) $img->getAttribute('width');
            if ($w > 0) {
                // Outlook sizes images by the width attribute: cap at the content column.
                $img->setAttribute('width', (string) min($w, 536));
            }
            $img->removeAttribute('height');
            $img->removeAttribute('srcset');
            $img->removeAttribute('sizes');
            $img->setAttribute('style', 'display:block;max-width:100%;width:auto;height:auto;border:0;outline:none;text-decoration:none;margin:12px auto;');
        }

        foreach (iterator_to_array($doc->getElementsByTagName('a')) as $a) {
            $a->setAttribute('target', '_blank');
            $a->setAttribute('rel', 'noopener');
            $style = $a->getAttribute('style');
            $a->setAttribute('style', trim('color:#17613f;text-decoration:underline;' . $style));
        }

        foreach (['p' => 'margin:0 0 14px 0;', 'ul' => 'margin:0 0 14px 0;padding-left:22px;', 'ol' => 'margin:0 0 14px 0;padding-left:22px;',
                  'blockquote' => 'margin:0 0 14px 0;padding:8px 14px;border-left:3px solid #cfe6d7;color:#5f6e66;',
                  'h1' => 'margin:0 0 12px 0;font-size:22px;line-height:28px;color:#18231e;', 'h2' => 'margin:0 0 12px 0;font-size:19px;line-height:25px;color:#18231e;',
                  'h3' => 'margin:0 0 10px 0;font-size:17px;line-height:23px;color:#18231e;'] as $tag => $css) {
            foreach (iterator_to_array($doc->getElementsByTagName($tag)) as $el) {
                $el->setAttribute('style', $css . $el->getAttribute('style'));
            }
        }

        $root = $doc->getElementById('__root');
        $out = '';
        foreach ($root->childNodes as $child) {
            $out .= $doc->saveHTML($child);
        }

        return $out;
    }

    /** Plain-text rendition of rich text, for the text/plain part. */
    public function htmlToText(?string $html): string
    {
        $html = (string) $html;
        // Keep link targets visible in plain text.
        $html = preg_replace_callback('#<a\s[^>]*href=["\']([^"\']+)["\'][^>]*>(.*?)</a>#is', function ($m) {
            $label = trim(strip_tags($m[2]));
            return $label !== '' && $label !== $m[1] ? "{$label} ({$m[1]})" : $m[1];
        }, $html);
        $text = $this->blockText($html);
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace("/[ \t]+/", ' ', $text);
        $text = preg_replace("/ *\n */", "\n", $text);

        return trim(preg_replace("/\n{3,}/", "\n\n", $text));
    }

    private function blockText(string $html): string
    {
        $html = preg_replace('#<br\s*/?>#i', "\n", $html);
        $html = preg_replace('#<li[^>]*>#i', "\n- ", $html);

        return preg_replace('#</(p|div|h[1-6]|li|ul|ol|blockquote|tr)>#i', "$0\n\n", $html);
    }

    // ---------------------------------------------------------------------
    // Daily quota (shared by posts and mailings)
    // ---------------------------------------------------------------------

    private function counterKey(): string
    {
        return 'newsletter_daily_count_' . Carbon::now($this->timezone)->format('Y-m-d');
    }

    public function sentToday(): int
    {
        return (int) Cache::get($this->counterKey(), 0);
    }

    public function remainingToday(): int
    {
        return max(0, $this->dailyLimit - $this->sentToday());
    }

    private function incrementDailyCount(): void
    {
        $key = $this->counterKey();
        Cache::add($key, 0, Carbon::now($this->timezone)->endOfDay()->addHour());
        Cache::increment($key);
    }

    /** Mail provider refused for the day: treat the quota as used up. */
    private function markQuotaExhausted(): void
    {
        Cache::put($this->counterKey(), max($this->sentToday(), $this->dailyLimit), Carbon::now($this->timezone)->endOfDay()->addHour());
    }

    public function resetDailyCount(): void
    {
        Cache::forget($this->counterKey());
    }

    public function quotaSnapshot(): array
    {
        return [
            'sent' => $this->sentToday(),
            'limit' => $this->dailyLimit,
            'remaining' => $this->remainingToday(),
            'resets_at' => Carbon::now($this->timezone)->addDay()->startOfDay()->toIso8601String(),
        ];
    }
}

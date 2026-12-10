<?php

namespace App\Http\Controllers;

use App\Models\Subscriber;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Newsletter unsubscribe link (every newsletter email carries one).
 *
 * GET only shows a confirmation page: mail security scanners and link
 * previewers open links in emails, so a GET must never remove anyone. The
 * button POSTs; mail clients' one-click unsubscribe (RFC 8058,
 * List-Unsubscribe-Post) POSTs to the same URL.
 */
class UnsubscribeController extends Controller
{
    public function show(string $token)
    {
        $subscriber = $this->find($token);

        return response()->view('newsletter.unsubscribe', [
            'state' => $subscriber ? 'confirm' : 'gone',
            'email' => $subscriber ? $this->maskEmail($subscriber->email) : null,
            'token' => $token,
        ])->header('X-Robots-Tag', 'noindex, nofollow');
    }

    public function unsubscribe(Request $request, string $token)
    {
        $subscriber = $this->find($token);
        if ($subscriber) {
            Log::info("Newsletter: subscriber #{$subscriber->id} unsubscribed");
            $subscriber->delete(); // mailing_recipients rows cascade
        }

        // One-click requests from mail clients only need a 2xx.
        return response()->view('newsletter.unsubscribe', [
            'state' => 'done',
            'email' => null,
            'token' => $token,
        ])->header('X-Robots-Tag', 'noindex, nofollow');
    }

    private function find(string $token): ?Subscriber
    {
        if (strlen($token) !== 64 || !ctype_alnum($token)) {
            return null;
        }

        return Subscriber::where('unsubscribe_token', $token)->first();
    }

    private function maskEmail(string $email): string
    {
        [$local, $domain] = array_pad(explode('@', $email, 2), 2, '');
        $visible = mb_substr($local, 0, min(2, mb_strlen($local)));

        return $visible . str_repeat('•', max(1, mb_strlen($local) - mb_strlen($visible))) . ($domain !== '' ? '@' . $domain : '');
    }
}

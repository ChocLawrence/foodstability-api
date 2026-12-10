<?php

namespace App\Http\Controllers;

use App\Exceptions\MailAccountException;
use App\Models\MailingRecipient;
use App\Models\Post;
use App\Models\Subscriber;
use App\Services\NewsletterEmailService;
use App\Traits\ApiResponser;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Emailing a published article to newsletter subscribers (console Posts page).
 */
class PostNewsletterController extends Controller
{
    use ApiResponser;

    /** @var NewsletterEmailService */
    protected $newsletter;

    public function __construct(NewsletterEmailService $newsletter)
    {
        $this->newsletter = $newsletter;
    }

    public function getPostRecipients($id)
    {
        $post = Post::find($id);
        if (!$post) {
            return $this->errorResponse('Post not found', 404);
        }

        return $this->successResponse($this->newsletter->recipientsFor(MailingRecipient::TYPE_POST, $post->id));
    }

    /**
     * POST posts/{id}/send-to-subscribers  { subscriber_ids: "1,2,3" }
     * Sends one chunk synchronously; already-sent subscribers are skipped.
     */
    public function sendPostToSubscribers(Request $request, $id)
    {
        $post = Post::find($id);
        if (!$post) {
            return $this->errorResponse('Post not found', 404);
        }

        $ids = $this->newsletter->parseSubscriberIds($request->input('subscriber_ids'));
        if (empty($ids)) {
            return $this->errorResponse('Select at least one subscriber.', 422);
        }
        if (!Subscriber::whereIn('id', $ids)->exists()) {
            return $this->errorResponse('None of the selected subscribers exist any more. Refresh the list.', 422);
        }

        $pending = Subscriber::whereIn('id', $ids)
            ->whereNotIn('id', MailingRecipient::where('content_type', MailingRecipient::TYPE_POST)
                ->where('content_id', $post->id)->where('sent', true)->select('subscriber_id'))
            ->exists();
        if (!$pending) {
            return $this->successResponse($this->newsletter->emptyBatch(count($ids)), 'All selected subscribers have already received this article.');
        }

        if ($this->newsletter->remainingToday() <= 0) {
            $q = $this->newsletter->quotaSnapshot();
            return $this->errorResponse("Today's email limit is used up ({$q['sent']}/{$q['limit']} sent). Try again tomorrow.", 429);
        }

        try {
            $batch = $this->newsletter->sendBatch(
                MailingRecipient::TYPE_POST,
                (int) $post->id,
                $ids,
                $this->newsletter->contentForPost($post)
            );
        } catch (MailAccountException $e) {
            return $this->errorResponse($e->getMessage(), 503);
        } catch (\Throwable $e) {
            Log::error("Post #{$post->id} newsletter send failed: " . $e->getMessage());
            return $this->errorResponse('Sending failed: ' . $e->getMessage(), 500);
        }

        $batch['sent_count'] = $this->newsletter->sentCount(MailingRecipient::TYPE_POST, $post->id);

        return $this->successResponse($batch, "Sent {$batch['sent']} email(s), {$batch['failed']} failed.");
    }
}

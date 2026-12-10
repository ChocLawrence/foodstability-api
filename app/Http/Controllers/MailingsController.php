<?php

namespace App\Http\Controllers;

use App\Models\Mailing;
use App\Exceptions\MailAccountException;
use App\Models\MailingRecipient;
use App\Models\Subscriber;
use App\Services\NewsletterEmailService;
use App\Traits\ApiResponser;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

/**
 * Custom mailings to newsletter subscribers (console Subscribers > Mailings),
 * plus the shared daily email quota used by the recipients modal.
 */
class MailingsController extends Controller
{
    use ApiResponser;

    /** @var NewsletterEmailService */
    protected $newsletter;

    public function __construct(NewsletterEmailService $newsletter)
    {
        $this->newsletter = $newsletter;
    }

    public function getDailyQuota()
    {
        return $this->successResponse($this->newsletter->quotaSnapshot());
    }

    /**
     * Clear today's send counter early (it resets by itself at midnight),
     * e.g. after the mail account's limit was raised.
     */
    public function resetDailyQuota()
    {
        $this->newsletter->resetDailyCount();

        return $this->successResponse($this->newsletter->quotaSnapshot(), "Today's email counter has been reset.");
    }

    public function getMailings()
    {
        $mailings = Mailing::with('user:id,firstname,lastname,email')->latest()->get();

        return $this->successResponse($mailings);
    }

    public function getMailing($id)
    {
        $mailing = Mailing::with('user:id,firstname,lastname,email')->find($id);
        if (!$mailing) {
            return $this->errorResponse('Mailing not found', 404);
        }

        return $this->successResponse($mailing);
    }

    public function createMailing(Request $request)
    {
        $validator = $this->validateMailing($request);
        if ($validator->fails()) {
            return $this->errorResponse($validator->messages(), 422);
        }

        $mailing = Mailing::create([
            'subject' => trim($request->input('subject')),
            'title' => trim($request->input('title')),
            'message' => $request->input('message'),
            'image_url' => $request->filled('image_url') ? trim($request->input('image_url')) : null,
            'status' => Mailing::STATUS_DRAFT,
            'sent_count' => 0,
            'created_by' => Auth::id(),
        ]);

        return $this->successResponse($mailing, 'Mailing created successfully', 201);
    }

    public function updateMailing(Request $request, $id)
    {
        $mailing = Mailing::find($id);
        if (!$mailing) {
            return $this->errorResponse('Mailing not found', 404);
        }
        if ($mailing->status === Mailing::STATUS_SENT || $mailing->sent_count > 0) {
            return $this->errorResponse('A mailing that has already been sent cannot be edited. Duplicate it instead.', 422);
        }

        $validator = $this->validateMailing($request);
        if ($validator->fails()) {
            return $this->errorResponse($validator->messages(), 422);
        }

        $mailing->update([
            'subject' => trim($request->input('subject')),
            'title' => trim($request->input('title')),
            'message' => $request->input('message'),
            'image_url' => $request->filled('image_url') ? trim($request->input('image_url')) : null,
        ]);

        return $this->successResponse($mailing, 'Mailing updated successfully');
    }

    public function deleteMailing($id)
    {
        $mailing = Mailing::find($id);
        if (!$mailing) {
            return $this->errorResponse('Mailing not found', 404);
        }

        $sent = $this->newsletter->sentCount(MailingRecipient::TYPE_MAILING, $mailing->id);
        if ($sent > 0) {
            return $this->errorResponse("This mailing has already been sent to {$sent} subscriber(s) and is kept as a record. It cannot be deleted.", 422);
        }

        MailingRecipient::where('content_type', MailingRecipient::TYPE_MAILING)->where('content_id', $mailing->id)->delete();
        $mailing->delete();

        return $this->successResponse(null, 'Mailing deleted successfully');
    }

    public function getMailingRecipients($id)
    {
        $mailing = Mailing::find($id);
        if (!$mailing) {
            return $this->errorResponse('Mailing not found', 404);
        }

        return $this->successResponse($this->newsletter->recipientsFor(MailingRecipient::TYPE_MAILING, $mailing->id));
    }

    /**
     * POST mailings/{id}/send-to-subscribers  { subscriber_ids: "1,2,3" }
     * Sends one chunk synchronously; already-sent subscribers are skipped.
     */
    public function sendMailingToSubscribers(Request $request, $id)
    {
        $mailing = Mailing::find($id);
        if (!$mailing) {
            return $this->errorResponse('Mailing not found', 404);
        }

        $ids = $this->newsletter->parseSubscriberIds($request->input('subscriber_ids'));
        if (empty($ids)) {
            return $this->errorResponse('Select at least one subscriber.', 422);
        }
        if (!Subscriber::whereIn('id', $ids)->exists()) {
            return $this->errorResponse('None of the selected subscribers exist any more. Refresh the list.', 422);
        }

        $pending = Subscriber::whereIn('id', $ids)
            ->whereNotIn('id', MailingRecipient::where('content_type', MailingRecipient::TYPE_MAILING)
                ->where('content_id', $mailing->id)->where('sent', true)->select('subscriber_id'))
            ->exists();
        if (!$pending) {
            return $this->successResponse($this->newsletter->emptyBatch(count($ids)), 'All selected subscribers have already received this mailing.');
        }

        if ($this->newsletter->remainingToday() <= 0) {
            $q = $this->newsletter->quotaSnapshot();
            return $this->errorResponse("Today's email limit is used up ({$q['sent']}/{$q['limit']} sent). Try again tomorrow.", 429);
        }

        try {
            $batch = $this->newsletter->sendBatch(
                MailingRecipient::TYPE_MAILING,
                (int) $mailing->id,
                $ids,
                $this->newsletter->contentForMailing($mailing)
            );
        } catch (MailAccountException $e) {
            return $this->errorResponse($e->getMessage(), 503);
        } catch (\Throwable $e) {
            Log::error("Mailing #{$mailing->id} send failed: " . $e->getMessage());
            return $this->errorResponse('Sending failed: ' . $e->getMessage(), 500);
        }

        $mailing->sent_count = $this->newsletter->sentCount(MailingRecipient::TYPE_MAILING, $mailing->id);
        if ($mailing->sent_count > 0) {
            $mailing->status = Mailing::STATUS_SENT;
        }
        $mailing->save();

        $batch['mailing'] = $mailing;

        return $this->successResponse($batch, "Sent {$batch['sent']} email(s), {$batch['failed']} failed.");
    }

    private function validateMailing(Request $request)
    {
        return Validator::make($request->all(), [
            'subject' => 'required|string|max:200',
            'title' => 'required|string|max:255',
            'message' => ['required', 'string', 'max:200000', function ($attribute, $value, $fail) {
                if (trim(html_entity_decode(strip_tags((string) $value, '<img>'), ENT_QUOTES | ENT_HTML5, 'UTF-8')) === '') {
                    $fail('The message is required.');
                }
            }],
            'image_url' => 'nullable|url|max:500',
        ]);
    }
}

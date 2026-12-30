<?php

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use App\Jobs\PostEmailReply;
use App\Support\ReplyAddress;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;
use Resend\Exceptions\WebhookSignatureVerificationException;
use Resend\WebhookSignature;

/**
 * Resend calls this for each email that arrives at the reply domain.
 */
class ResendController extends Controller
{
    public function __invoke(Request $request): Response
    {
        abort_unless(ReplyAddress::isAvailable(), 404);

        try {
            WebhookSignature::verify(
                $request->getContent(),
                array_map(fn (array $values): ?string => $values[0] ?? null, $request->headers->all()),
                config('services.resend.webhook_secret'),
            );
        } catch (WebhookSignatureVerificationException) {
            abort(403);
        }

        $id = $request->json('data.email_id');

        if ($request->json('type') === 'email.received' && is_string($id)) {
            $addresses = array_filter(Arr::flatten([$request->json('data.to'), $request->json('data.received_for')]), is_string(...));

            // Mail to any other address at this domain is not for us.
            if (ReplyAddress::find($addresses) !== null) {
                PostEmailReply::dispatch($id, array_values($addresses));
            }
        }

        return response()->noContent();
    }
}

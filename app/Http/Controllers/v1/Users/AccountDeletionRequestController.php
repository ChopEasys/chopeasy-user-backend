<?php

namespace App\Http\Controllers\v1\Users;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Throwable;

class AccountDeletionRequestController extends Controller
{
    public function store(Request $request)
    {
        $validated = $request->validate([
            'full_name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email:rfc', 'max:190'],
            'account_type' => ['required', 'in:customer,vendor'],
            'details' => ['nullable', 'string', 'max:1000'],
        ]);

        $supportEmail = config('services.account_deletion_email', 'chopeasyng@gmail.com');
        $subject = 'ChopEasy account deletion request';
        $body = implode("\n", [
            'A user submitted an account deletion request through the ChopEasy website.',
            '',
            'Name: ' . $validated['full_name'],
            'Account email: ' . $validated['email'],
            'Account type: ' . ucfirst($validated['account_type']),
            'Additional details: ' . ($validated['details'] ?? 'None provided'),
            '',
            'Please verify account ownership and process the request according to the ChopEasy retention policy.',
        ]);

        try {
            Mail::raw($body, function ($message) use ($supportEmail, $subject, $validated) {
                $message->to($supportEmail)
                    ->replyTo($validated['email'], $validated['full_name'])
                    ->subject($subject);
            });
        } catch (Throwable $exception) {
            report($exception);

            return response()->json([
                'message' => 'We could not send your request right now. Please email chopeasyng@gmail.com from the email address on your account.',
            ], 503);
        }

        return response()->json([
            'message' => 'Your deletion request has been sent to ChopEasy Support. We will contact you at the account email to verify and process it.',
        ], 202);
    }
}

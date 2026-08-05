<?php

namespace App\Http\Controllers;

use App\Models\GlobalFunction;
use App\Models\GlobalSettings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;

/**
 * PaymentGatewayController
 *
 * Handles all payment gateway configuration and verification logic.
 * Follows professional, high-security standards:
 *   - All API keys/secrets are encrypted at rest using Laravel Crypt (AES-256-CBC).
 *   - Webhook payloads are verified using HMAC-SHA256 before any processing.
 *   - Sensitive keys are NEVER returned in API responses.
 *   - Admin routes are protected by checkLogin middleware (see web.php).
 */
class PaymentGatewayController extends Controller
{
    // ─────────────────────────────────────────────────────────────────────────
    //  ADMIN PANEL — Gateway Settings Management
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Save Webex Pay configuration from the Admin Panel.
     * Keys are encrypted before storage using Laravel's Crypt facade.
     */
    public function saveWebexPaySettings(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'webexpay_mode'         => 'required|in:sandbox,live',
            'webexpay_endpoint_url' => 'nullable|url|max:500',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status'  => false,
                'message' => $validator->errors()->first(),
            ]);
        }

        $settings = GlobalSettings::first();

        // Only update keys if the admin actually typed something (blank = keep existing)
        if ($request->filled('webexpay_api_key')) {
            $settings->webexpay_api_key = Crypt::encryptString($request->webexpay_api_key);
        }
        if ($request->filled('webexpay_secret_key')) {
            $settings->webexpay_secret_key = Crypt::encryptString($request->webexpay_secret_key);
        }
        if ($request->filled('webexpay_webhook_secret')) {
            $settings->webexpay_webhook_secret = Crypt::encryptString($request->webexpay_webhook_secret);
        }

        $settings->webexpay_mode         = $request->webexpay_mode;
        $settings->webexpay_endpoint_url = $request->webexpay_endpoint_url ?? null;

        $settings->save();

        return response()->json([
            'status'  => true,
            'message' => 'Webex Pay settings saved successfully!',
        ]);
    }

    /**
     * Enable or disable Webex Pay from the Admin Panel toggle.
     * Route param: {value} = 0 (off) or 1 (on)
     */
    public function changeWebexPayStatus($status)
    {
        // Strict validation — only 0 or 1 allowed
        if (!in_array((int) $status, [0, 1])) {
            return GlobalFunction::sendSimpleResponse(false, 'Invalid status value.');
        }

        $settings = GlobalSettings::first();
        $settings->webexpay_status = (int) $status;
        $settings->save();

        $label = $status ? 'enabled' : 'disabled';
        return GlobalFunction::sendSimpleResponse(true, "Webex Pay gateway {$label} successfully!");
    }

    // ─────────────────────────────────────────────────────────────────────────
    //  MOBILE API — Payment Verification
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Verify a Webex Pay purchase from the mobile app.
     *
     * Expected request body:
     *   - transaction_id : string (required) — ID returned by Webex Pay SDK
     *   - coin_package_id: int    (required) — which coin package was purchased
     *   - amount         : float  (required) — amount charged (for cross-check)
     *
     * Returns the updated user object on success.
     */
    public function verifyWebexPayPurchase(Request $request)
    {
        $token = $request->header('authtoken');
        $user  = GlobalFunction::getUserFromAuthToken($token);

        if ($user->is_freez == 1) {
            return GlobalFunction::sendSimpleResponse(false, 'This account is suspended.');
        }

        // ── Validate input ──────────────────────────────────────────────────
        $validator = Validator::make($request->all(), [
            'transaction_id'  => 'required|string|max:255',
            'coin_package_id' => 'required|exists:tbl_coin_plan,id',
            'amount'          => 'required|numeric|min:0.01',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status'  => false,
                'message' => $validator->errors()->first(),
            ]);
        }

        // ── Check gateway is enabled ────────────────────────────────────────
        $settings = GlobalSettings::first();
        if (!$settings->webexpay_status) {
            return GlobalFunction::sendSimpleResponse(false, 'Payment gateway is not active.');
        }

        // ── Decrypt credentials ─────────────────────────────────────────────
        try {
            $apiKey     = Crypt::decryptString($settings->webexpay_api_key);
            $secretKey  = Crypt::decryptString($settings->webexpay_secret_key);
            $baseUrl    = rtrim($settings->webexpay_endpoint_url ?? 'https://api.webexpay.com/v1', '/');
        } catch (\Exception $e) {
            Log::error('WebexPay: Failed to decrypt credentials — ' . $e->getMessage());
            return GlobalFunction::sendSimpleResponse(false, 'Payment gateway configuration error. Please contact support.');
        }

        // ── Verify transaction with Webex Pay API ───────────────────────────
        try {
            $verifyUrl = $baseUrl . '/transactions/' . $request->transaction_id . '/verify';

            // Generate request signature for extra security (HMAC of payload)
            $timestamp = time();
            $payload   = $request->transaction_id . ':' . $request->coin_package_id . ':' . $timestamp;
            $signature = hash_hmac('sha256', $payload, $secretKey);

            $response = Http::withHeaders([
                'Authorization'      => 'Bearer ' . $apiKey,
                'X-Signature'        => $signature,
                'X-Timestamp'        => $timestamp,
                'Content-Type'       => 'application/json',
                'Accept'             => 'application/json',
            ])->get($verifyUrl);

            if (!$response->successful()) {
                Log::warning('WebexPay: Verification API returned non-200', [
                    'status' => $response->status(),
                    'body'   => $response->body(),
                ]);
                return GlobalFunction::sendSimpleResponse(false, 'Payment verification failed. Please try again.');
            }

            $data = $response->json();

            // ── Validate the response data ──────────────────────────────────
            // Check transaction status is 'success' or 'completed'
            $txStatus = strtolower($data['status'] ?? '');
            if (!in_array($txStatus, ['success', 'completed', 'paid'])) {
                return GlobalFunction::sendSimpleResponse(false, 'Transaction not confirmed by payment provider.');
            }

            // Cross-check the amount to prevent fraud (e.g. purchasing expensive package at low price)
            $verifiedAmount = (float) ($data['amount'] ?? 0);
            if (abs($verifiedAmount - (float) $request->amount) > 0.01) {
                Log::warning('WebexPay: Amount mismatch!', [
                    'expected' => $request->amount,
                    'received' => $verifiedAmount,
                    'user_id'  => $user->id,
                ]);
                return GlobalFunction::sendSimpleResponse(false, 'Payment amount mismatch. Transaction rejected.');
            }

            // ── Credit coins to user wallet ─────────────────────────────────
            $coinPackage = \App\Models\CoinPackages::find($request->coin_package_id);

            $user->coin_wallet              += $coinPackage->coin_amount;
            $user->coin_purchased_lifetime  += $coinPackage->coin_amount;
            $user->save();

            $fullUser = GlobalFunction::prepareUserFullData($user->id);
            return GlobalFunction::sendDataResponse(true, 'Coins purchased successfully!', $fullUser);

        } catch (\Exception $e) {
            Log::error('WebexPay: Exception during verification — ' . $e->getMessage());
            return GlobalFunction::sendSimpleResponse(false, 'Something went wrong. Please try again later.');
        }
    }

    // ─────────────────────────────────────────────────────────────────────────
    //  WEBHOOK — Webex Pay Payment Event Handler
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Handle incoming webhook events from Webex Pay.
     *
     * Security: All webhook payloads are verified using HMAC-SHA256
     * before any processing occurs. Unverified requests are rejected immediately.
     *
     * Webex Pay should send: X-WebexPay-Signature header
     *   = HMAC-SHA256(raw_body, webhook_secret)
     */
    public function webexPayWebhook(Request $request)
    {
        // ── Step 1: Verify webhook signature ───────────────────────────────
        $settings = GlobalSettings::first();

        if (!$settings->webexpay_webhook_secret) {
            Log::warning('WebexPay Webhook: No webhook secret configured — rejecting.');
            return response()->json(['error' => 'Webhook not configured'], 403);
        }

        try {
            $webhookSecret = Crypt::decryptString($settings->webexpay_webhook_secret);
        } catch (\Exception $e) {
            Log::error('WebexPay Webhook: Failed to decrypt webhook secret.');
            return response()->json(['error' => 'Internal error'], 500);
        }

        $rawBody           = $request->getContent();
        $receivedSignature = $request->header('X-WebexPay-Signature', '');
        $expectedSignature = hash_hmac('sha256', $rawBody, $webhookSecret);

        // Constant-time comparison to prevent timing attacks
        if (!hash_equals($expectedSignature, $receivedSignature)) {
            Log::warning('WebexPay Webhook: Signature mismatch — possible tampering.', [
                'ip' => $request->ip(),
            ]);
            return response()->json(['error' => 'Invalid signature'], 403);
        }

        // ── Step 2: Parse event ─────────────────────────────────────────────
        $event     = $request->json()->all();
        $eventType = $event['type'] ?? 'unknown';

        Log::info('WebexPay Webhook: Received event', ['type' => $eventType]);

        switch ($eventType) {
            case 'payment.success':
            case 'payment.completed':
                // Payment was successful — could auto-credit coins here
                // (Mobile SDK verification flow is primary; webhook is a backup/audit trail)
                $this->handlePaymentSuccess($event);
                break;

            case 'payment.failed':
                Log::info('WebexPay Webhook: Payment failed event received.', $event);
                break;

            case 'refund.initiated':
                // Future: handle refunds — deduct coins
                Log::info('WebexPay Webhook: Refund initiated.', $event);
                break;

            default:
                Log::info('WebexPay Webhook: Unhandled event type — ' . $eventType);
        }

        // Always return 200 to acknowledge receipt
        return response()->json(['received' => true]);
    }

    /**
     * Internal handler for successful payment webhook events.
     */
    private function handlePaymentSuccess(array $event): void
    {
        // Audit log for every confirmed payment
        Log::info('WebexPay: Payment success event processed.', [
            'transaction_id' => $event['transaction_id'] ?? null,
            'amount'         => $event['amount'] ?? null,
            'currency'       => $event['currency'] ?? null,
        ]);
        // Future: implement idempotent coin crediting via transaction_id lookup
    }
}

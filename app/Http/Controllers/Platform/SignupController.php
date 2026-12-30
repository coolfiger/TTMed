<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Platform\PlatformSettings;
use App\Signups\SignupService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Receives the free-trial and demo forms from the TTMed website (ttmed.app).
 * The website is static, so it posts here across sites: only the configured website origin
 * may read the answers, and the forms are protected by reCAPTCHA, a trap field and rate limits.
 */
class SignupController extends Controller
{
    public function __construct(private PlatformSettings $settings) {}

    private function website(): string
    {
        return rtrim((string) $this->settings->get('website.url', 'https://ttmed.app'), '/');
    }

    private function cors(JsonResponse $res, Request $request): JsonResponse
    {
        if ($request->headers->get('Origin') === $this->website()) {
            $res->headers->set('Access-Control-Allow-Origin', $this->website());
            $res->headers->set('Vary', 'Origin');
        }
        $res->headers->set('Cache-Control', 'no-store');
        return $res;
    }

    /** What the website needs to load reCAPTCHA: only the public site key. */
    public function config(Request $request): JsonResponse
    {
        return $this->cors(response()->json(['recaptcha_site_key' => (string) $this->settings->get('recaptcha.site_key', '')]), $request);
    }

    public function store(Request $request, SignupService $signups)
    {
        $origin = $request->headers->get('Origin');
        if ($origin && $origin !== $this->website() && $origin !== $request->getSchemeAndHttpHost()) {
            abort(403, 'Forms are only accepted from the TTMed website.');
        }
        $json = $request->expectsJson();
        $type = in_array($request->input('type'), ['demo', 'contact'], true) ? $request->input('type') : 'trial';
        $page = $this->website() . match ($type) { 'demo' => '/demo.html', 'contact' => '/contact.html', default => '/free-trial.html' };

        try {
            $signups->submit($request->except(['_token']), $request->ip(), $request->userAgent());
        } catch (ValidationException $e) {
            if ($json) return $this->cors(response()->json(['ok' => false, 'errors' => $e->errors()], 422), $request);
            return redirect()->away($page . '?error=' . rawurlencode(collect($e->errors())->flatten()->first()));
        }

        $message = match ($type) {
            'trial' => 'Thank you for your interest in TTMed. We\'ve received your sign-up and will email your login details once your centre is set up, usually within one business day.',
            'demo' => 'Thank you for your interest in TTMed. We\'ve received your request and will contact you to arrange your demo, usually within one business day.',
            default => 'Thank you for your interest in TTMed. We\'ve received your message and will reply, usually within one business day.',
        };
        if ($json) return $this->cors(response()->json(['ok' => true, 'message' => $message]), $request);
        return redirect()->away($this->website() . '/thank-you.html?type=' . $type);
    }
}

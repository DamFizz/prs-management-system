<?php

namespace App\Http\Controllers;

use App\Models\NotificationSetting;
use App\Services\WhatsAppService;
use App\Support\WhatsApp;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Connect your own WhatsApp for PRS alerts (free, via CallMeBot). It gets the same alerts as
 * Telegram, and each person picks which kinds they want.
 */
class WhatsAppController extends Controller
{
    public function __construct(private readonly WhatsAppService $whatsapp) {}

    public function show(Request $request): View
    {
        return view('whatsapp.show', [
            'link' => $request->user()->whatsappLink,
            'topics' => $this->topicsFor($request),
            'setupUrl' => WhatsAppService::SETUP_URL,
        ]);
    }

    /** Save the number and key, after a test message proves they work. */
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'phone' => ['required', 'string', 'max:20'],
            'apikey' => ['required', 'string', 'max:40', 'regex:/^[A-Za-z0-9]+$/'],
        ], ['apikey.regex' => 'The key is the short code CallMeBot sent you (letters and numbers only).']);

        $number = WhatsApp::normalize($data['phone']);
        if (! $number) {
            return back()->withInput()->withErrors(['phone' => 'Enter your WhatsApp number, e.g. 012-345 6789.']);
        }

        $error = $this->whatsapp->send($number, $data['apikey'], "*PRS Management System*\nWhatsApp alerts are connected. ✅");
        if ($error) {
            return back()->withInput()->withErrors(['apikey' => $error]);
        }

        $request->user()->whatsappLink()->updateOrCreate([], ['phone' => $number, 'apikey' => $data['apikey'], 'linked_at' => now()]);

        return redirect()->route('whatsapp.show')->with('success', 'WhatsApp connected — check your WhatsApp for the test message.');
    }

    public function topics(Request $request): RedirectResponse
    {
        $link = $request->user()->whatsappLink;
        abort_unless($link, 404);

        $available = array_keys($this->topicsFor($request));
        $wanted = array_intersect((array) $request->input('topics', []), $available);
        $link->update(['muted_topics' => array_values(array_diff($available, $wanted)) ?: null]);

        return back()->with('success', 'WhatsApp preferences saved.');
    }

    public function destroy(Request $request): RedirectResponse
    {
        $request->user()->whatsappLink()->delete();

        return redirect()->route('whatsapp.show')->with('success', 'WhatsApp disconnected.');
    }

    /**
     * @return array<string, array{label: string, hint: string, permission: string}>
     */
    private function topicsFor(Request $request): array
    {
        return array_filter(NotificationSetting::TOPICS, fn (array $topic) => $request->user()->can($topic['permission']));
    }
}

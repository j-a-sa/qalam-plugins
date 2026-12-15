<?php

namespace QalamPortal\Http;

use App\Http\Controllers\FrontendController;
use App\Themes\ThemeRenderer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use QalamMemberships\Access;
use QalamMemberships\Plugin as Memberships;
use QalamPortal\Models\PortalFile;
use QalamPortal\Portal;
use Symfony\Component\HttpFoundation\Response;

class PortalController
{
    public function index(Request $request): Response
    {
        $locale = FrontendController::bootLocale();
        $request->attributes->set('qalam.no_cache', true);
        $member = Access::member();

        if (! $member) {
            return redirect()->to(Memberships::url('/login', $locale).'?return='.rawurlencode('/'.ltrim($request->getPathInfo(), '/')));
        }

        $client = Portal::client();
        $title = (string) Portal::plugin()?->setting('title_'.$locale) ?: __('qalam-portal::messages.title');

        $response = app(ThemeRenderer::class)->render(['@qalam-portal/page'], [
            'portal' => [
                'title' => $title,
                'html' => view('qalam-portal::portal', [
                    'member' => $member,
                    'ready' => $client !== null,
                    'intro' => (string) Portal::plugin()?->setting('intro_'.$locale),
                    'sections' => $client ? Portal::sections($client) : [],
                    'account' => Memberships::url('/account', $locale),
                ])->render(),
            ],
            'seo' => ['title' => $title, 'noindex' => true],
        ]);

        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('X-Robots-Tag', 'noindex');

        return $response;
    }

    public function quotation(Request $request, int $id): Response
    {
        $client = $this->client($request);
        abort_unless(app(\App\Plugins\PluginManager::class)->isActive('qalam-quotations'), 404);
        $quotation = \QalamQuotations\Models\Quotation::query()->whereKey($id)->where('status', '!=', 'draft')
            ->whereRaw('LOWER(customer_email) = ?', [Portal::email($client)])->first();
        abort_unless($quotation, 404);

        return $this->pdf(\QalamQuotations\Http\QuotationController::binary($quotation), $quotation->filename());
    }

    public function invoice(Request $request, int $id): Response
    {
        $client = $this->client($request);
        abort_unless(app(\App\Plugins\PluginManager::class)->isActive('qalam-invoice'), 404);
        $invoice = \QalamInvoice\Models\Invoice::query()->whereKey($id)->where('status', 'issued')
            ->whereRaw('LOWER(customer_email) = ?', [Portal::email($client)])->first();
        abort_unless($invoice, 404);

        return $this->pdf(\QalamInvoice\Http\InvoiceController::binary($invoice), $invoice->filename('pdf'));
    }

    public function file(Request $request, int $id): Response
    {
        $client = $this->client($request);
        $file = PortalFile::query()->whereKey($id)->where('email', Portal::email($client))->first();
        abort_unless($file && PortalFile::safe((string) $file->path) && Storage::disk(PortalFile::DISK)->exists($file->path), 404);

        $file->forceFill(['downloaded_at' => now()])->saveQuietly();

        return Storage::disk(PortalFile::DISK)->download($file->path, (string) $file->original_name, [
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
        ]);
    }

    private function client(Request $request): \QalamMemberships\Models\Member
    {
        $request->attributes->set('qalam.no_cache', true);
        $client = Portal::client();
        abort_unless($client, 404);

        return $client;
    }

    private function pdf(string $binary, string $name): Response
    {
        return response($binary, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.str_replace('"', '', $name).'"',
            'Cache-Control' => 'private, no-store',
            'X-Robots-Tag' => 'noindex',
        ]);
    }
}

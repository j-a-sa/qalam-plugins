<?php

namespace QalamContracts\Http;

use App\Http\Controllers\FrontendController;
use App\Themes\ThemeRenderer;
use Illuminate\Http\Request;
use QalamContracts\Contracts;
use QalamContracts\Models\Contract;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

class ContractController
{
    public function show(Request $request, string $reference): Response
    {
        $locale = FrontendController::bootLocale();
        $request->attributes->set('qalam.no_cache', true);
        $contract = $this->contract($reference, $request->query('k'));

        if ($contract->status === 'sent' && $contract->viewed_at === null) {
            $contract->forceFill(['viewed_at' => now()])->saveQuietly();
        }

        $response = app(ThemeRenderer::class)->render(['@qalam-contracts/page'], [
            'contract_page' => [
                'title' => $contract->title,
                'locale' => $contract->locale,
                'dir' => \App\Support\Locales::dir((string) $contract->locale),
                'html' => view('qalam-contracts::public', [
                    'contract' => $contract,
                    'key' => (string) $contract->access_key,
                    'drawing' => Contracts::drawingAllowed(),
                    'notice' => match ((string) $request->query('done')) {
                        'signed' => __('qalam-contracts::messages.signed_done'),
                        'declined' => __('qalam-contracts::messages.declined_done'),
                        'closed' => __('qalam-contracts::messages.not_open'),
                        default => null,
                    },
                    'error' => match ((string) $request->query('error')) {
                        'name' => __('qalam-contracts::messages.error_name'),
                        'agree' => __('qalam-contracts::messages.error_agree'),
                        'signature' => __('qalam-contracts::messages.error_signature'),
                        default => null,
                    },
                    'locale' => $locale,
                ])->render(),
            ],
            'seo' => ['title' => $contract->number.' · '.$contract->title, 'noindex' => true],
        ]);

        $response->headers->set('Referrer-Policy', 'no-referrer');
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('X-Robots-Tag', 'noindex');

        return $response;
    }

    public function sign(Request $request, string $reference): Response
    {
        $contract = $this->contract($reference, $request->input('k'));
        $back = $contract->link().'&';
        $name = trim(preg_replace('/\s+/u', ' ', (string) $request->input('name')) ?? '');

        if (! $contract->canBeSigned()) {
            return redirect()->to($back.'done=closed');
        }

        if (mb_strlen($name) < 3 || mb_strlen($name) > 160) {
            return redirect()->to($back.'error=name#sign');
        }

        if (! $request->boolean('agree')) {
            return redirect()->to($back.'error=agree#sign');
        }

        $signature = null;
        $drawn = (string) $request->input('signature', '');

        if ($drawn !== '' && Contracts::drawingAllowed()) {
            $signature = Contracts::signature($drawn);

            if ($signature === null) {
                return redirect()->to($back.'error=signature#sign');
            }
        }

        try {
            Contracts::sign($contract, $name, $signature, (string) $request->ip(), (string) $request->userAgent());
        } catch (RuntimeException) {
            return redirect()->to($back.'done=closed');
        }

        return redirect()->to($back.'done=signed');
    }

    public function decline(Request $request, string $reference): Response
    {
        $contract = $this->contract($reference, $request->input('k'));

        try {
            Contracts::decline($contract, trim((string) $request->input('reason')));
        } catch (RuntimeException) {
            return redirect()->to($contract->link().'&done=closed');
        }

        return redirect()->to($contract->link().'&done=declined');
    }

    public function pdf(Request $request, string $reference): Response
    {
        $contract = $this->contract($reference, $request->query('k'));

        return response(Contracts::pdf($contract), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$contract->number.'.pdf"',
            'Cache-Control' => 'private, no-store',
            'X-Robots-Tag' => 'noindex',
        ]);
    }

    private function contract(string $reference, mixed $key): Contract
    {
        $contract = Contract::query()->where('reference', $reference)->first();
        abort_unless($contract && $contract->opensWith($key) && ! in_array($contract->status, ['draft', 'cancelled'], true), 404);

        return $contract;
    }
}

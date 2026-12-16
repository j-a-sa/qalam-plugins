<?php

namespace QalamContracts;

use App\Plugins\Hooks;
use App\Plugins\Plugin as BasePlugin;
use QalamContracts\Filament\Resources\Contracts\ContractResource;
use QalamContracts\Models\Contract;
use Throwable;

class Plugin extends BasePlugin
{
    public function register(): void
    {
        Hooks::filter('qalam-crm.documents', function (array $rows, $contact) {
            try {
                $email = mb_strtolower((string) ($contact->email ?? ''));

                if ($email === '') {
                    return $rows;
                }

                foreach (Contract::query()->where('client_email', $email)->latest('id')->limit(50)->get() as $contract) {
                    $rows[] = [
                        'type' => __('qalam-contracts::messages.contract'),
                        'number' => $contract->number,
                        'date' => $contract->signed_at ?? $contract->created_at,
                        'status' => __('qalam-contracts::messages.status_'.$contract->status),
                        'total' => null,
                        'url' => Contracts::adminUrl($contract),
                    ];
                }
            } catch (Throwable $e) {
                report($e);
            }

            return $rows;
        });

        Hooks::filter('dashboard.metrics', function (array $metrics) {
            if (! ContractResource::canViewAny()) {
                return $metrics;
            }

            try {
                $waiting = Contract::query()->where('status', 'sent')->count();
                $metrics[] = [
                    'key' => 'qalam-contracts.waiting',
                    'label' => __('qalam-contracts::messages.dashboard_label'),
                    'icon' => 'heroicon-o-pencil-square',
                    'sort' => 46,
                    'value' => Contract::query()->where('status', 'signed')->where('signed_at', '>=', now()->startOfMonth())->count(),
                    'url' => ContractResource::getUrl(),
                    'attention' => $waiting > 0 ? ['count' => $waiting, 'text' => trans_choice('qalam-contracts::messages.dashboard_waiting', $waiting, ['count' => $waiting]), 'tone' => 'tint'] : null,
                ];
            } catch (Throwable $e) {
                report($e);
            }

            return $metrics;
        });
    }

    public function adminResources(): array
    {
        return [ContractResource::class];
    }
}

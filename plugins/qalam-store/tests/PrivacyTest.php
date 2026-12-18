<?php

use App\Core\Privacy\PersonalData;
use App\Plugins\PluginManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use QalamStore\Models\Order;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

it('exports orders but keeps them on erase, saying why', function () {
    expect(app(PluginManager::class)->activate('qalam-saudi-business'))->toBe([])
        ->and(app(PluginManager::class)->activate('qalam-store'))->toBe([]);
    $order = Order::query()->create(['status' => 'pending', 'payment_method' => 'bank', 'customer_name' => 'سارة', 'email' => 'sara@example.com', 'phone' => '0551234567', 'address' => ['city' => 'الرياض'], 'subtotal' => 100, 'total' => 100]);

    expect(PersonalData::export('sara@example.com')['groups']['qalam-store-orders']['items'][0])->toMatchArray(['customer_name' => 'سارة', 'number' => $order->number]);

    $summary = PersonalData::erase('sara@example.com');

    expect($summary['qalam-store-orders'])->toMatchArray(['erased' => 0, 'kept' => 1])
        ->and($summary['qalam-store-orders']['reason'])->toBe(__('qalam-store::messages.privacy_kept'))
        ->and($order->fresh()->customer_name)->toBe('سارة');
});

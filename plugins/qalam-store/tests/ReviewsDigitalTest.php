<?php

use App\Core\Settings\Settings;
use App\Models\User;
use App\Plugins\PluginManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use QalamDownloads\Models\File;
use QalamStore\Filament\Resources\Reviews\Pages\ListReviews;
use QalamStore\Models\Order;
use QalamStore\Models\Product;
use QalamStore\Models\Review;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

beforeEach(function () {
    config(['mail.default' => 'array']);
    Storage::fake('local');
    app(Settings::class)->set('plugin.qalam-store', ['bank_iban' => 'SA0380000000608010167519', 'shipping_fee' => 25, 'vat_rate' => 15, 'prices_include_vat' => true]);
    foreach (['qalam-saudi-business', 'qalam-store', 'qalam-downloads'] as $slug) {
        expect(app(PluginManager::class)->activate($slug))->toBe([]);
    }
    Storage::disk('local')->put('qalam-downloads/guide.pdf', '%PDF-1.4 guide');
    $this->file = File::query()->create(['title' => 'دليل التصوير', 'path' => 'qalam-downloads/guide.pdf', 'original_name' => 'guide.pdf', 'access' => 'store']);
    $this->ebook = Product::query()->create(['name' => 'كتاب إلكتروني', 'price' => 5000, 'download_id' => $this->file->id]);
    $this->mug = Product::query()->create(['name' => 'كوب', 'price' => 10000, 'stock' => 5]);
});

function qsrOrder(array $items): Order
{
    test()->postJson('/store/checkout', [
        'name' => 'سارة أحمد', 'phone' => '0551234567', 'email' => 'sara@example.com', 'city' => 'الرياض', 'district' => 'العليا', 'street' => 'التحلية',
        'method' => 'bank', 'items' => json_encode($items), '_t' => Crypt::encryptString((string) (now()->timestamp - 30)),
    ])->assertOk()->assertJson(['ok' => true]);

    return Order::query()->with('items')->latest('id')->first();
}

it('sells digital products: no shipping, and the file only after payment', function () {
    $order = qsrOrder([$this->ebook->id => 1]);
    $item = $order->items->first();
    expect($order->shipping)->toBe(0)->and($item->download_id)->toBe($this->file->id);

    $url = route('qalam-store.download', ['number' => $order->number, 'item' => $item->id, 't' => $order->token]);
    $this->get($url)->assertNotFound();
    $this->get($order->url())->assertOk()->assertDontSee('guide.pdf');

    $order->update(['payment_status' => 'paid']);
    $this->get($order->url())->assertOk()->assertSee(__('qalam-store::messages.your_downloads'))->assertSee($url, false);
    $this->get($url)->assertOk()->assertDownload('guide.pdf');
    $this->get(route('qalam-store.download', ['number' => $order->number, 'item' => $item->id, 't' => 'wrong']))->assertNotFound();

    $this->get('/download/'.$this->file->slug)->assertNotFound();
    expect(File::query()->available()->pluck('id')->all())->not->toContain($this->file->id);

    $mixed = qsrOrder([$this->ebook->id => 1, $this->mug->id => 1]);
    expect($mixed->shipping)->toBe(2500);
});

it('lets buyers of a paid order review each product once, shown after approval', function () {
    $order = qsrOrder([$this->mug->id => 1]);
    $post = fn (array $data) => $this->post(route('qalam-store.review'), $data + ['number' => $order->number, 't' => $order->token, 'product' => $this->mug->id, 'rating' => 5, 'body' => 'جودة ممتازة']);

    $post([])->assertNotFound();
    $order->update(['payment_status' => 'paid']);
    $this->get($order->url())->assertOk()->assertSee(__('qalam-store::messages.write_review'));

    $post(['t' => 'wrong'])->assertNotFound();
    $post(['product' => $this->ebook->id])->assertRedirect($order->url().'&review=invalid#qs-reviews');
    $post(['rating' => 9])->assertRedirect($order->url().'&review=invalid#qs-reviews');
    $post([])->assertRedirect($order->url().'&review=thanks#qs-reviews');
    $post(['rating' => 1, 'body' => 'تغيير'])->assertRedirect();

    $review = Review::query()->sole();
    expect($review)->rating->toBe(5)->body->toBe('جودة ممتازة')->name->toBe('سارة')->is_approved->toBeFalse();
    $this->get($order->url())->assertSee(__('qalam-store::messages.reviewed'));
    $this->get('/store/'.$this->mug->slug)->assertOk()->assertDontSee('جودة ممتازة')->assertDontSee('aggregateRating', false);

    $this->actingAs(User::factory()->role('admin')->create());
    Livewire::test(ListReviews::class)->assertCanSeeTableRecords([$review])->callTableAction('approve', $review);

    $this->get('/store/'.$this->mug->slug)->assertOk()->assertSee('جودة ممتازة')
        ->assertSee('"aggregateRating":{"@type":"AggregateRating","ratingValue":5', false);
});

it('publishes reviews straight away when moderation is off, and hides them when reviews are off', function () {
    app(Settings::class)->set('plugin.qalam-store', array_merge((array) app(Settings::class)->get('plugin.qalam-store'), ['reviews_moderation' => false]));
    $order = qsrOrder([$this->mug->id => 1]);
    $order->update(['payment_status' => 'paid']);
    $this->post(route('qalam-store.review'), ['number' => $order->number, 't' => $order->token, 'product' => $this->mug->id, 'rating' => 4])->assertRedirect();
    $this->get('/store/'.$this->mug->slug)->assertSee(__('qalam-store::messages.reviews'));

    app(Settings::class)->set('plugin.qalam-store', array_merge((array) app(Settings::class)->get('plugin.qalam-store'), ['reviews_enabled' => false]));
    $this->get('/store/'.$this->mug->slug)->assertDontSee(__('qalam-store::messages.reviews'));
    $this->get($order->url())->assertDontSee(__('qalam-store::messages.write_review'));
});

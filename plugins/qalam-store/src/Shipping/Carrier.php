<?php

namespace QalamStore\Shipping;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * One shipping company. Requests go only to the fixed official hosts in each carrier's HOSTS, with short
 * timeouts; secrets are only ever sent in requests to those hosts and are never logged.
 */
abstract class Carrier
{
    public const TIMEOUT = 15;

    public const RATE_TIMEOUT = 4;

    public function __construct(protected array $config) {}

    abstract public function id(): string;

    /** The company name staff and customers see, in the order's tracking_carrier field. */
    abstract public function name(): string;

    abstract public function configured(): bool;

    public function enabled(): bool
    {
        return (bool) ($this->config[$this->id().'_enabled'] ?? false) && $this->configured();
    }

    public function testMode(): bool
    {
        return (bool) ($this->config[$this->id().'_test'] ?? true);
    }

    public function supportsRates(): bool
    {
        return false;
    }

    /** Checks the account details with a harmless request; throws CarrierException with the reason. */
    abstract public function test(): void;

    /**
     * Creates the shipment.
     *
     * @return array{awb: string, label: ?string}
     */
    abstract public function create(Parcel $parcel): array;

    /** The label as PDF bytes, fetched from the carrier each time (labels are never kept on disk). */
    abstract public function label(string $awb, ?string $reference): string;

    /**
     * The latest status of each shipment, keyed by AWB; shipments the carrier did not report are left out.
     *
     * @param  list<string>  $awbs
     * @return array<string, array{status: string, text: string}>
     */
    abstract public function track(array $awbs): array;

    /** The price of sending $kilos to $city, in halalas, or null. */
    public function rate(string $city, float $kilos, int $pieces): ?int
    {
        return null;
    }

    /** The carrier's public tracking page for a shipment. */
    abstract public function trackingUrl(string $awb): string;

    abstract protected function base(): string;

    protected function http(int $timeout = self::TIMEOUT): PendingRequest
    {
        return Http::baseUrl($this->base())->acceptJson()->asJson()->timeout($timeout)->connectTimeout(min(5, $timeout))->withoutRedirecting();
    }

    /** Runs a request, turning connection failures into a readable CarrierException. */
    protected function send(callable $request): Response
    {
        try {
            return $request();
        } catch (ConnectionException) {
            throw CarrierException::from($this->name(), __('qalam-store::shipping.error_unreachable'), true);
        } catch (CarrierException $e) {
            throw $e;
        } catch (Throwable $e) {
            report(new \RuntimeException('Shipping carrier request failed: '.$this->id().' '.$e::class));

            throw CarrierException::from($this->name(), __('qalam-store::shipping.error_unreachable'), true);
        }
    }

    public static function validAwb(mixed $awb): ?string
    {
        $awb = is_scalar($awb) ? trim((string) $awb) : '';

        return preg_match('/^[A-Za-z0-9\-]{5,40}$/', $awb) ? $awb : null;
    }

    public static function cleanText(mixed $text, int $max = 200): string
    {
        return is_scalar($text) ? mb_substr(trim((string) preg_replace('/\s+/u', ' ', strip_tags((string) $text))), 0, $max) : '';
    }

    /** Only a real PDF under 5 MB is passed on to staff. */
    protected function pdf(?string $bytes): string
    {
        if (! is_string($bytes) || ! str_starts_with($bytes, '%PDF-') || strlen($bytes) > 5 * 1024 * 1024) {
            throw CarrierException::from($this->name(), __('qalam-store::shipping.error_label'));
        }

        return $bytes;
    }
}

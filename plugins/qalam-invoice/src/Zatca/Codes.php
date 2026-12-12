<?php

namespace QalamInvoice\Zatca;

final class Codes
{
    public const EXEMPTIONS = [
        'VATEX-SA-29' => ['E', 'Financial services mentioned in Article 29 of the VAT Regulations', 'الخدمات المالية المذكورة في المادة 29 من اللائحة'],
        'VATEX-SA-29-7' => ['E', 'Life insurance services mentioned in Article 29 of the VAT Regulations', 'خدمات التأمين على الحياة المذكورة في المادة 29 من اللائحة'],
        'VATEX-SA-30' => ['E', 'Real estate transactions mentioned in Article 30 of the VAT Regulations', 'التوريدات العقارية المذكورة في المادة 30 من اللائحة'],
        'VATEX-SA-32' => ['Z', 'Export of goods', 'صادرات السلع'],
        'VATEX-SA-33' => ['Z', 'Export of services', 'صادرات الخدمات'],
        'VATEX-SA-34-1' => ['Z', 'The international transport of Goods', 'النقل الدولي للسلع'],
        'VATEX-SA-34-2' => ['Z', 'international transport of passengers', 'النقل الدولي للركاب'],
        'VATEX-SA-34-3' => ['Z', 'services directly connected and incidental to a Supply of international passenger transport', 'الخدمات المرتبطة مباشرة أو عرضياً بتوريد النقل الدولي للركاب'],
        'VATEX-SA-34-4' => ['Z', 'Supply of a qualifying means of transport', 'توريد وسائل النقل المؤهلة'],
        'VATEX-SA-34-5' => ['Z', 'Any services relating to Goods or passenger transportation, as defined in article twenty five of these Regulations', 'الخدمات ذات الصلة بنقل السلع أو الركاب وفق المادة الخامسة والعشرين من اللائحة'],
        'VATEX-SA-35' => ['Z', 'Medicines and medical equipment', 'الأدوية والمعدات الطبية'],
        'VATEX-SA-36' => ['Z', 'Qualifying metals', 'المعادن المؤهلة'],
        'VATEX-SA-EDU' => ['Z', 'Private education to citizen', 'الخدمات التعليمية الخاصة للمواطن'],
        'VATEX-SA-HEA' => ['Z', 'Private healthcare to citizen', 'الخدمات الصحية الخاصة للمواطن'],
        'VATEX-SA-MLTRY' => ['Z', 'supply of qualified military goods', 'توريد السلع العسكرية المؤهلة'],
        'VATEX-SA-OOS' => ['O', 'Not subject to VAT', 'خارج نطاق ضريبة القيمة المضافة'],
    ];

    public const SELLER_SCHEMES = ['CRN', 'MOM', 'MLS', '700', 'SAG', 'OTH'];

    public const BUYER_SCHEMES = ['TIN', 'CRN', 'MOM', 'MLS', '700', 'SAG', 'NAT', 'GCC', 'IQA', 'OTH'];

    public const PAYMENT_MEANS = ['10', '30', '42', '48', '1'];

    public const TYPE_CODES = ['invoice' => '388', 'credit' => '381', 'debit' => '383'];

    public static function exemptions(string $category, string $locale = 'ar'): array
    {
        $out = [];

        foreach (self::EXEMPTIONS as $code => [$cat, $en, $ar]) {
            if ($cat === $category) {
                $out[$code] = $code.' — '.($locale === 'ar' ? $ar : $en);
            }
        }

        return $out;
    }

    public static function exemptionText(?string $code, ?string $custom = null): string
    {
        if ($code === 'VATEX-SA-OOS' && trim((string) $custom) !== '') {
            return trim((string) $custom);
        }

        return self::EXEMPTIONS[$code][1] ?? '';
    }

    public static function exemptionCategory(?string $code): ?string
    {
        return self::EXEMPTIONS[$code][0] ?? null;
    }

    public static function transaction(string $scope): string
    {
        return $scope === 'simplified' ? '0200000' : '0100000';
    }
}


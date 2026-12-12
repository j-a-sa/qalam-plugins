<?php
/** @var array $d */
/** @var string $mode */
/** @var array $show */
/** @var callable $e */
/** @var callable $nl */
$accent = $d['accent'];
$print = $mode === 'print';
$tax = $d['tax'];
$meansAr = ['10' => 'نقداً', '30' => 'تحويل', '42' => 'حساب بنكي', '48' => 'بطاقة', '1' => 'غير محدد'];
$meansEn = ['10' => 'Cash', '30' => 'Credit transfer', '42' => 'Bank account', '48' => 'Bank card', '1' => 'Not defined'];
$schemes = ['NAT' => 'الهوية الوطنية / National ID', 'IQA' => 'الإقامة / Iqama', 'CRN' => 'السجل التجاري / CR', 'TIN' => 'الرقم المميز / TIN', 'MOM' => 'ترخيص البلدية / MOMRAH', 'MLS' => 'ترخيص الموارد البشرية / MHRSD', '700' => 'الرقم الموحد / 700', 'SAG' => 'ترخيص الاستثمار / MISA', 'GCC' => 'هوية خليجية / GCC ID', 'OTH' => 'أخرى / Other'];
?><!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="utf-8">
<title><?= $e($d['number']) ?> — <?= $e($d['seller']['name_ar'] ?: $d['seller']['name_en']) ?></title>
<style>
<?php if ($print): ?>
@font-face{font-family:'QalamInvoice';src:url('<?= $e($d['font_url']['R']) ?>') format('truetype');font-weight:400}
@font-face{font-family:'QalamInvoice';src:url('<?= $e($d['font_url']['B']) ?>') format('truetype');font-weight:700}
@page{size:<?= $e($d['paper']) ?>;margin:12mm}
html{background:#eef0f3}
body{margin:0;font-family:'QalamInvoice',Tahoma,sans-serif;-webkit-print-color-adjust:exact;print-color-adjust:exact}
.sheet{max-width:186mm;margin:16px auto;background:#fff;padding:12mm;box-shadow:0 2px 18px rgba(0,0,0,.08);position:relative}
.bar{position:sticky;top:0;z-index:5;display:flex;gap:8px;justify-content:center;padding:10px;background:#111827}
.bar a,.bar button{font:inherit;font-size:13px;border:0;border-radius:6px;padding:8px 16px;cursor:pointer;text-decoration:none;background:#fff;color:#111827}
.bar .primary{background:<?= $e($accent) ?>;color:#fff}
.print-footer{margin-top:8mm}
@media print{html{background:#fff}.bar{display:none}.sheet{margin:0;padding:0;box-shadow:none;max-width:none}}
<?php endif; ?>
body{font-family:<?= $print ? "'QalamInvoice',Tahoma,sans-serif" : 'plex' ?>;font-size:9pt;color:#1f2933;line-height:1.45}
table{border-collapse:collapse;width:100%}
td,th{vertical-align:top}
.num{direction:ltr;unicode-bidi:embed}
.muted{color:#6b7280}
.small{font-size:7.5pt}
.head td{padding:0 0 4mm 0;vertical-align:middle}
.head .ar{text-align:right;width:38%}
.head .en{text-align:left;width:38%}
.head .logo{text-align:center;width:24%}
.head .name{font-size:13pt;font-weight:bold;color:#111827}
.title td{background:<?= $e($accent) ?>;color:#fff;padding:2.5mm 4mm;font-weight:bold;font-size:14pt}
.title .t-ar{text-align:right}
.title .t-en{text-align:left;letter-spacing:1.2pt}
.draft td{background:#fef3c7;color:#92400e;text-align:center;font-weight:bold;padding:1.5mm;font-size:9pt}
.seller td{padding:2mm 2.5mm;border-bottom:0.3mm solid #e5e7eb;font-size:8pt}
.seller .lbl{color:#6b7280;font-size:7pt}
.box{border:0.3mm solid #d1d5db}
.box td{padding:1.4mm 2.5mm;border-bottom:0.2mm solid #eef0f3}
.box .l-ar{color:#6b7280;white-space:nowrap;text-align:right;width:26%}
.box .l-en{color:#6b7280;white-space:nowrap;text-align:left;width:26%}
.box .val{font-weight:bold;text-align:center}
.box .cap td{background:#f3f4f6;font-weight:bold;color:#111827;border-bottom:0.3mm solid #d1d5db}
.items th{background:#f3f4f6;color:#111827;font-weight:bold;font-size:7.5pt;padding:2mm 1.2mm;border-bottom:0.5mm solid <?= $e($accent) ?>;text-align:center}
.items th small{font-weight:normal;color:#6b7280;font-size:6.5pt}
.items td{padding:1.6mm 1.2mm;border-bottom:0.2mm solid #e5e7eb;text-align:center;font-size:8pt}
.items td.desc{text-align:right}
.items .en-name{direction:ltr;text-align:left;color:#4b5563;font-size:7.5pt}
.items .note{color:#6b7280;font-size:7pt}
.totals td{padding:1.6mm 2.5mm;border-bottom:0.2mm solid #e5e7eb}
.totals .l-ar{text-align:right;color:#4b5563;width:40%}
.totals .l-en{text-align:left;color:#4b5563;width:32%}
.totals .amt{text-align:center;font-weight:bold;white-space:nowrap}
.totals .grand td{background:<?= $e($accent) ?>;color:#fff;font-weight:bold;font-size:10pt;border:0}
.words{background:#f9fafb;border:0.3mm solid #e5e7eb}
.words td{padding:1.8mm 3mm;line-height:1.6}
.section td{padding:2mm 2.5mm;vertical-align:top}
.section .h td{background:#f3f4f6;font-weight:bold;padding:1.6mm 2.5mm}
.sign td{padding:2mm 2.5mm;text-align:center;vertical-align:bottom}
.sign .line{border-top:0.3mm solid #9ca3af;padding-top:1.5mm;color:#4b5563}
.qr{text-align:center;padding-top:4mm}
.gap{height:3.5mm}
</style>
</head>
<body>
<?php if ($print): ?>
<div class="bar">
    <button class="primary" onclick="window.print()">طباعة <span dir="ltr">· Print</span></button>
    <a href="<?= $e($d['pdf_url']) ?>">تنزيل <span dir="ltr">· Download PDF</span></a>
    <a href="<?= $e($d['back_url']) ?>">رجوع <span dir="ltr">· Back</span></a>
</div>
<div class="sheet">
<?php endif; ?>

<table class="head">
    <tr>
        <td class="ar">
            <?php if ($show['legal_name'] && $d['seller']['name_ar'] !== ''): ?><div class="name"><?= $e($d['seller']['name_ar']) ?></div><?php endif; ?>
        </td>
        <td class="logo">
            <?php if ($show['logo'] && $d['logo']): ?><img src="<?= $e($d['logo']) ?>" style="max-height:22mm;max-width:45mm" alt=""><?php endif; ?>
        </td>
        <td class="en" dir="ltr">
            <?php if ($show['legal_name'] && $d['seller']['name_en'] !== ''): ?><div class="name"><?= $e($d['seller']['name_en']) ?></div><?php endif; ?>
        </td>
    </tr>
</table>

<table class="title">
    <tr>
        <td class="t-ar"><?= $e($d['title_ar']) ?></td>
        <td class="t-en" dir="ltr"><?= $e($d['title_en']) ?></td>
    </tr>
</table>

<?php if ($d['draft']): ?>
<table class="draft"><tr><td>مسودة — ليست فاتورة صادرة <span dir="ltr">· DRAFT — not an issued invoice</span></td></tr></table>
<?php endif; ?>

<?php
$sellerCells = [];
if ($tax && $d['seller']['vat'] !== '') {
    $sellerCells[] = ['الرقم الضريبي', 'VAT No.', '<span class="num">'.$e($d['seller']['vat']).'</span>'];
}
if ($show['cr'] && $d['seller']['cr'] !== '') {
    $sellerCells[] = ['السجل التجاري', 'CR No.', '<span class="num">'.$e($d['seller']['cr']).'</span>'];
}
if ($show['cr'] && $d['seller']['id'] !== '') {
    $sellerCells[] = ['رقم الترخيص', 'License No.', '<span class="num">'.$e($d['seller']['id']).'</span>'];
}
if ($show['address'] && $d['seller']['address'] !== '') {
    $sellerCells[] = ['العنوان الوطني', 'National Address', $e($d['seller']['address'])];
}
if ($show['contact'] && ($d['seller']['phone'] !== '' || $d['seller']['email'] !== '')) {
    $sellerCells[] = ['التواصل', 'Contact', implode('<br>', array_filter(['<span class="num">'.$e($d['seller']['phone']).'</span>', $e($d['seller']['email'])], fn ($v) => strip_tags($v) !== ''))];
}
?>
<?php if ($sellerCells !== []): ?>
<table class="seller">
    <tr>
        <?php foreach ($sellerCells as [$ar, $en, $value]): ?>
        <td>
            <div class="lbl"><?= $e($ar) ?> / <span dir="ltr"><?= $e($en) ?></span></div>
            <div><?= $value ?></div>
        </td>
        <?php endforeach; ?>
    </tr>
</table>
<?php endif; ?>

<div class="gap"></div>

<table>
    <tr>
        <td style="width:50%;padding-left:2mm">
            <table class="box">
                <tr class="cap"><td class="l-ar">بيانات المستند</td><td></td><td class="l-en" dir="ltr">Document Details</td></tr>
                <tr><td class="l-ar">الرقم</td><td class="val"><span class="num"><?= $e($d['number']) ?></span></td><td class="l-en" dir="ltr">Number</td></tr>
                <tr><td class="l-ar">تاريخ الإصدار</td><td class="val"><span class="num"><?= $e(trim($d['date'].' '.$d['time'])) ?></span></td><td class="l-en" dir="ltr">Issue Date</td></tr>
                <?php if ($show['hijri'] && $d['date_hijri_ar'] !== ''): ?>
                <tr><td class="l-ar">التاريخ الهجري</td><td class="val"><?= $e($d['date_hijri_ar']) ?></td><td class="l-en" dir="ltr">Hijri Date</td></tr>
                <?php endif; ?>
                <?php if ($d['supply_date'] !== ''): ?>
                <tr><td class="l-ar">تاريخ التوريد</td><td class="val"><span class="num"><?= $e($d['supply_date']) ?></span></td><td class="l-en" dir="ltr">Supply Date</td></tr>
                <?php endif; ?>
                <?php if ($d['due_date'] !== ''): ?>
                <tr><td class="l-ar">تاريخ الاستحقاق</td><td class="val"><span class="num"><?= $e($d['due_date']) ?></span></td><td class="l-en" dir="ltr">Due Date</td></tr>
                <?php endif; ?>
                <?php if ($d['reference'] !== ''): ?>
                <tr><td class="l-ar">رقم الطلب</td><td class="val"><span class="num"><?= $e($d['reference']) ?></span></td><td class="l-en" dir="ltr">Order No.</td></tr>
                <?php endif; ?>
                <?php if ($d['kind'] !== 'invoice'): ?>
                <tr><td class="l-ar">الفاتورة الأصلية</td><td class="val"><span class="num"><?= $e(trim($d['original_number'].($d['original_date'] !== '' ? ' — '.$d['original_date'] : ''))) ?></span></td><td class="l-en" dir="ltr">Original Invoice</td></tr>
                <tr><td class="l-ar">سبب الإصدار</td><td class="val"><?= $e($d['reason']) ?></td><td class="l-en" dir="ltr">Reason</td></tr>
                <?php endif; ?>
                <tr><td class="l-ar">طريقة الدفع</td><td class="val"><?= $e($meansAr[$d['payment_means']] ?? $d['payment_means']) ?> <span class="small muted" dir="ltr"><?= $e($meansEn[$d['payment_means']] ?? '') ?></span></td><td class="l-en" dir="ltr">Payment</td></tr>
            </table>
        </td>
        <td style="width:50%;padding-right:2mm">
            <table class="box">
                <tr class="cap"><td class="l-ar">بيانات العميل</td><td></td><td class="l-en" dir="ltr">Customer Details</td></tr>
                <tr><td class="l-ar">الاسم</td><td class="val"><?= $e($d['customer']['name'] !== '' ? $d['customer']['name'] : '—') ?></td><td class="l-en" dir="ltr">Name</td></tr>
                <?php if ($tax && $d['customer']['vat'] !== ''): ?>
                <tr><td class="l-ar">الرقم الضريبي</td><td class="val"><span class="num"><?= $e($d['customer']['vat']) ?></span></td><td class="l-en" dir="ltr">VAT No.</td></tr>
                <?php endif; ?>
                <?php if ($d['customer']['id'] !== ''): ?>
                <tr><td class="l-ar">رقم الهوية</td><td class="val"><span class="num"><?= $e($d['customer']['id']) ?></span><div class="small muted"><?= $e($schemes[$d['customer']['id_scheme']] ?? $d['customer']['id_scheme']) ?></div></td><td class="l-en" dir="ltr">ID</td></tr>
                <?php endif; ?>
                <?php if ($d['customer']['address'] !== ''): ?>
                <tr><td class="l-ar">العنوان</td><td class="val"><?= $e($d['customer']['address']) ?></td><td class="l-en" dir="ltr">Address</td></tr>
                <?php endif; ?>
                <?php if ($show['customer_contact'] && $d['customer']['phone'] !== ''): ?>
                <tr><td class="l-ar">الجوال</td><td class="val"><span class="num"><?= $e($d['customer']['phone']) ?></span></td><td class="l-en" dir="ltr">Mobile</td></tr>
                <?php endif; ?>
                <?php if ($show['customer_contact'] && $d['customer']['email'] !== ''): ?>
                <tr><td class="l-ar">البريد</td><td class="val"><span class="num"><?= $e($d['customer']['email']) ?></span></td><td class="l-en" dir="ltr">Email</td></tr>
                <?php endif; ?>
            </table>
        </td>
    </tr>
</table>

<div class="gap"></div>

<table class="items">
    <thead>
        <tr>
            <th style="width:5%">#</th>
            <th style="text-align:right">الوصف<br><small>Description</small></th>
            <?php if ($show['sku']): ?><th>الرمز<br><small>SKU</small></th><?php endif; ?>
            <?php if ($show['unit']): ?><th>الوحدة<br><small>Unit</small></th><?php endif; ?>
            <th>الكمية<br><small>Qty</small></th>
            <th>سعر الوحدة<br><small>Unit Price</small></th>
            <?php if ($d['has_discount']): ?><th>الخصم<br><small>Discount</small></th><?php endif; ?>
            <?php if ($tax): ?>
            <th>المبلغ الخاضع<br><small>Taxable</small></th>
            <th>النسبة<br><small>Rate</small></th>
            <th>الضريبة<br><small>VAT</small></th>
            <th>الإجمالي شامل الضريبة<br><small>Total incl. VAT</small></th>
            <?php else: ?>
            <th>الإجمالي<br><small>Total</small></th>
            <?php endif; ?>
        </tr>
    </thead>
    <tbody>
        <?php foreach ($d['lines'] as $line): ?>
        <tr>
            <td class="num"><?= $e($line['n']) ?></td>
            <td class="desc">
                <?= $e($line['name_ar'] !== '' ? $line['name_ar'] : $line['name_en']) ?>
                <?php if ($line['name_ar'] !== '' && $line['name_en'] !== ''): ?><div class="en-name" dir="ltr"><?= $e($line['name_en']) ?></div><?php endif; ?>
                <?php if ($line['description'] !== ''): ?><div class="note"><?= $nl($line['description']) ?></div><?php endif; ?>
            </td>
            <?php if ($show['sku']): ?><td class="num"><?= $e($line['sku']) ?></td><?php endif; ?>
            <?php if ($show['unit']): ?><td><?= $e($line['unit_ar']) ?><?php if ($line['unit_en'] !== '' && $line['unit_en'] !== $line['unit_ar']): ?><div class="small muted" dir="ltr"><?= $e($line['unit_en']) ?></div><?php endif; ?></td><?php endif; ?>
            <td class="num"><?= $e($line['quantity']) ?></td>
            <td class="num"><?= $e($line['unit_price']) ?></td>
            <?php if ($d['has_discount']): ?><td class="num"><?= $e($line['discount']) ?></td><?php endif; ?>
            <?php if ($tax): ?>
            <td class="num"><?= $e($line['net']) ?></td>
            <td class="num"><?= $e($line['rate']) ?></td>
            <td class="num"><?= $e($line['vat']) ?></td>
            <td class="num"><strong><?= $e($line['total']) ?></strong></td>
            <?php else: ?>
            <td class="num"><strong><?= $e($line['net']) ?></strong></td>
            <?php endif; ?>
        </tr>
        <?php endforeach; ?>
    </tbody>
</table>

<div class="gap"></div>

<table>
    <tr>
        <td style="width:45%;padding-left:3mm;vertical-align:top">
            <?php if ($show['amount_words']): ?>
            <table class="words">
                <tr><td style="text-align:right"><strong>المبلغ كتابةً:</strong> <?= $e($d['words_ar']) ?></td></tr>
                <tr><td dir="ltr" style="text-align:left"><strong>Amount in words:</strong> <?= $e($d['words_en']) ?></td></tr>
            </table>
            <?php endif; ?>
            <?php foreach ($d['exemptions'] as $x): ?>
            <table><tr><td class="small muted" style="padding-top:2mm;text-align:right">(<?= $e($x['category']) ?>) <?= $e($x['text_ar']) ?> — <span class="num"><?= $e($x['amount']) ?></span></td><td class="small muted" dir="ltr" style="padding-top:2mm;text-align:left"><?= $e($x['code']) ?>: <?= $e($x['text_en']) ?></td></tr></table>
            <?php endforeach; ?>
            <table><tr><td class="small muted" style="padding-top:2mm;text-align:right"><?= $e($d['amounts_note_ar']) ?></td><td class="small muted" dir="ltr" style="padding-top:2mm;text-align:left"><?= $e($d['amounts_note_en']) ?></td></tr></table>
            <?php if ($d['qr']): ?>
            <div class="qr"><img src="<?= $e($d['qr']) ?>" style="width:32mm;height:32mm" alt="QR"></div>
            <?php endif; ?>
        </td>
        <td style="width:55%;vertical-align:top">
            <table class="totals">
                <tr><td class="l-ar">الإجمالي<?= $tax ? ' غير شامل الضريبة' : '' ?></td><td class="amt num"><?= $e($d['totals']['gross']) ?></td><td class="l-en" dir="ltr">Total<?= $tax ? ' excl. VAT' : '' ?></td></tr>
                <?php if ($d['has_discount']): ?>
                <tr><td class="l-ar">مجموع الخصومات</td><td class="amt num">- <?= $e($d['totals']['discount']) ?></td><td class="l-en" dir="ltr">Discount</td></tr>
                <?php endif; ?>
                <?php if ($tax): ?>
                <tr><td class="l-ar">الإجمالي الخاضع للضريبة</td><td class="amt num"><?= $e($d['totals']['subtotal']) ?></td><td class="l-en" dir="ltr">Total Taxable Amount</td></tr>
                <tr><td class="l-ar">مجموع ضريبة القيمة المضافة</td><td class="amt num"><?= $e($d['totals']['vat']) ?></td><td class="l-en" dir="ltr">Total VAT</td></tr>
                <?php endif; ?>
                <?php if ($d['totals']['rounding'] !== null): ?>
                <tr><td class="l-ar">الإجمالي<?= $tax ? ' شامل الضريبة' : '' ?></td><td class="amt num"><?= $e($d['totals']['total']) ?></td><td class="l-en" dir="ltr">Total<?= $tax ? ' incl. VAT' : '' ?></td></tr>
                <tr><td class="l-ar">فرق التقريب</td><td class="amt num"><?= $e($d['totals']['rounding']) ?></td><td class="l-en" dir="ltr">Rounding</td></tr>
                <tr class="grand"><td class="l-ar" style="color:#fff">المبلغ المستحق</td><td class="amt num"><?= $e($d['totals']['payable']) ?> <?= $e($d['currency']) ?></td><td class="l-en" dir="ltr" style="color:#fff">Amount Due</td></tr>
                <?php else: ?>
                <tr class="grand"><td class="l-ar" style="color:#fff">الإجمالي<?= $tax ? ' شامل الضريبة' : ' المستحق' ?></td><td class="amt num"><?= $e($d['totals']['total']) ?> <?= $e($d['currency']) ?></td><td class="l-en" dir="ltr" style="color:#fff">Total<?= $tax ? ' incl. VAT' : ' Due' ?></td></tr>
                <?php endif; ?>
            </table>
        </td>
    </tr>
</table>

<?php foreach ([['notes', 'ملاحظات', 'Notes'], ['terms', 'الشروط والأحكام', 'Terms & Conditions']] as [$key, $ar, $en]): ?>
<?php if ($show[$key] && ($d[$key.'_ar'] !== '' || $d[$key.'_en'] !== '')): ?>
<div class="gap"></div>
<table class="section">
    <tr class="h"><td style="text-align:right;width:50%"><?= $e($ar) ?></td><td dir="ltr" style="text-align:left;width:50%"><?= $e($en) ?></td></tr>
    <tr>
        <td style="text-align:right"><?= $nl($d[$key.'_ar']) ?></td>
        <td dir="ltr" style="text-align:left"><?= $nl($d[$key.'_en']) ?></td>
    </tr>
</table>
<?php endif; ?>
<?php endforeach; ?>

<?php if ($show['bank'] && $d['bank']['iban'] !== '' && $d['kind'] !== 'credit'): ?>
<div class="gap"></div>
<table class="box">
    <tr class="cap"><td class="l-ar">بيانات الحساب البنكي</td><td></td><td class="l-en" dir="ltr">Bank Details</td></tr>
    <?php if ($d['bank']['name'] !== ''): ?><tr><td class="l-ar">البنك</td><td class="val"><?= $e($d['bank']['name']) ?></td><td class="l-en" dir="ltr">Bank</td></tr><?php endif; ?>
    <?php if ($d['bank']['account'] !== ''): ?><tr><td class="l-ar">اسم الحساب</td><td class="val"><?= $e($d['bank']['account']) ?></td><td class="l-en" dir="ltr">Account Name</td></tr><?php endif; ?>
    <tr><td class="l-ar">الآيبان</td><td class="val"><span class="num"><?= $e($d['bank']['iban']) ?></span></td><td class="l-en" dir="ltr">IBAN</td></tr>
</table>
<?php endif; ?>

<?php if ($show['signature'] || $show['stamp']): ?>
<div class="gap"></div>
<table class="sign" style="page-break-inside:avoid">
    <tr>
        <?php if ($show['signature']): ?>
        <td style="width:50%">
            <?php if ($d['signature']): ?><img src="<?= $e($d['signature']) ?>" style="max-height:18mm;max-width:45mm" alt=""><br><?php endif; ?>
            <div class="line">
                <?= $e($d['signatory']['name'] !== '' ? $d['signatory']['name'] : 'التوقيع') ?>
                <?php if ($d['signatory']['title'] !== ''): ?><div class="small"><?= $e($d['signatory']['title']) ?></div><?php endif; ?>
                <div class="small" dir="ltr">Authorized Signature</div>
            </div>
        </td>
        <?php endif; ?>
        <?php if ($show['stamp']): ?>
        <td style="width:50%">
            <?php if ($d['stamp']): ?><img src="<?= $e($d['stamp']) ?>" style="max-height:28mm;max-width:40mm" alt=""><?php endif; ?>
            <div class="line">الختم<div class="small" dir="ltr">Company Stamp</div></div>
        </td>
        <?php endif; ?>
    </tr>
</table>
<?php endif; ?>

<?php if ($print): ?>
<div class="print-footer"><?= QalamInvoice\Document\Template::footer(['show' => ['page_numbers' => false]] + $d) ?></div>
</div>
<?php if ($d['autoprint']): ?><script nonce="<?= e(\App\Core\Security\Csp::nonce()) ?>">window.addEventListener('load',function(){setTimeout(function(){window.print()},400)})</script><?php endif; ?>
<?php endif; ?>
</body>
</html>

<?php

namespace QalamInvoice\Support;

/** VAT and money maths live in Qalam core since 0.4.2 (the same rules Quotations use). */
class_alias(\App\Core\Business\VatCalculator::class, 'QalamInvoice\\Support\\Calculator');

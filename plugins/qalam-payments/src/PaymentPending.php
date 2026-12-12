<?php

namespace QalamPayments;

use RuntimeException;

/** The gateway could not be reached or did not answer in time, so the payment may still have been made. */
final class PaymentPending extends RuntimeException {}

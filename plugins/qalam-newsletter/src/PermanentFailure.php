<?php

namespace QalamNewsletter;

use RuntimeException;

/** A sync push the receiver refused for good (bad key, bad request); it is not tried again. */
final class PermanentFailure extends RuntimeException {}

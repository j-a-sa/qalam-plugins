<?php

namespace QalamAiAssistant\Agent;

use RuntimeException;

/** A tool call Claude made that cannot run; the message goes back to the model as an error result. */
final class ToolError extends RuntimeException {}

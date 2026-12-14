<?php

namespace Webkul\Workspace\Platform;

/** A safe, actionable provider message; never includes credentials or raw provider responses. */
class IntegrationException extends \RuntimeException {}

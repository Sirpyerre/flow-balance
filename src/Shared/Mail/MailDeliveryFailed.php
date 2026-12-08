<?php

declare(strict_types=1);

namespace FlowBalance\Shared\Mail;

use RuntimeException;

/** Never carries the message body or the credentials: only what is safe to log. */
final class MailDeliveryFailed extends RuntimeException {}

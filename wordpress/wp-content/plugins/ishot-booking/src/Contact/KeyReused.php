<?php
namespace IShot\Booking\Contact;

use RuntimeException;

/** An idempotency key came back with different content: nothing was stored, and the first enquiry stands. */
final class KeyReused extends RuntimeException {}

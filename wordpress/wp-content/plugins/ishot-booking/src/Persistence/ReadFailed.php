<?php
namespace IShot\Booking\Persistence;

use RuntimeException;

/**
 * The database could not answer. wpdb gives a failed SELECT the same result as an empty one, so without this a
 * booking would be reported as "not found". Nothing was changed; asking again is safe. Maps to HTTP 503 `ishot_busy`.
 */
final class ReadFailed extends RuntimeException {}

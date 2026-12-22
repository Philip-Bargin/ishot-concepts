<?php
/**
 * Journal category filter (R-3-16): the chips of src/pages/Journal.jsx:90-96 at eafae59 as links to the category
 * archives. Prints nothing when no term has a published post.
 *
 * @package IShot\Blocks
 *
 * @var array<string, mixed> $attributes Block attributes.
 */

defined( 'ABSPATH' ) || exit;

echo \IShot\Blocks\TermFilters::render( (array) $attributes ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Every value is escaped in Chips::render().

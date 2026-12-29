<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

/*
 * For Psalm alone, over php-stubs/wordpress-stubs: that package tells get_post's and get_posts's answers apart in
 * PHPStan's notation, which Psalm can't read, leaves out arguments get_posts takes (has_password), and calls a
 * permalink text where a filter or a missing post makes it false.
 */

/**
 * @param int|WP_Post|null $post
 * @param 'OBJECT' $output
 * @param string $filter
 *
 * @return WP_Post|null
 */
function get_post($post = null, $output = 'OBJECT', $filter = 'raw') {}

/**
 * @param array<string, mixed> $args
 *
 * @return ($args is array{fields: 'ids', ...} ? array<int, int> : array<int, WP_Post>)
 */
function get_posts($args = []) {}

/**
 * @param int|WP_Post $post
 * @param bool $leavename
 *
 * @return string|false
 */
function get_permalink($post = 0, $leavename = false) {}

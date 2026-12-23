<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpSeo\Wp;

use WpSeo\Stored;

/** Asks the database about many posts at once. */
final class Posts
{
    /** What everybody may see. An upload is as public as the post it belongs to. */
    private const PUBLIC = "FROM %i AS p LEFT JOIN %i AS parent ON parent.ID = p.post_parent
        WHERE p.post_type = %s AND p.post_password = '' AND p.post_date <> '0000-00-00 00:00:00'
        AND (p.post_status = 'publish' OR (p.post_type = 'attachment' AND parent.post_status = 'publish' AND parent.post_password = ''))";

    public static function count(string $type): int
    {
        /** @var \wpdb $wpdb */
        global $wpdb;

        return Stored::number($wpdb->get_var(Stored::text($wpdb->prepare('SELECT COUNT(*) ' . self::PUBLIC, $wpdb->posts, $wpdb->posts, $type))));
    }

    /** @return list<\WP_Post> the longest unchanged first */
    public static function some(string $type, int $offset, int $count): array
    {
        /** @var \wpdb $wpdb */
        global $wpdb;
        $ids = array_map(Stored::number(...), $wpdb->get_col(Stored::text($wpdb->prepare('SELECT p.ID ' . self::PUBLIC . ' ORDER BY p.post_modified, p.ID LIMIT %d OFFSET %d', $wpdb->posts, $wpdb->posts, $type, $count, $offset))));

        return $ids === [] ? [] : array_values(get_posts(['post_type' => $type, 'post_status' => ['publish', 'inherit'], 'post__in' => $ids, 'orderby' => 'post__in', 'numberposts' => -1]));
    }

    /** When any post of this type last changed. */
    public static function modified(string $type): string
    {
        /** @var \wpdb $wpdb */
        global $wpdb;
        $gmt = Stored::text($wpdb->get_var(Stored::text($wpdb->prepare("SELECT MAX(post_modified_gmt) FROM %i WHERE post_type = %s AND post_status IN ('publish', 'inherit')", $wpdb->posts, $type))));

        return self::moment($gmt);
    }

    /** @return array<int, string> by the id of the term: when a post in it last changed */
    public static function modifiedByTerm(string $taxonomy): array
    {
        /** @var \wpdb $wpdb */
        global $wpdb;
        $rows = $wpdb->get_results(Stored::text($wpdb->prepare(
            "SELECT t.term_id AS term, MAX(p.post_modified_gmt) AS modified FROM %i AS t
            INNER JOIN %i AS r ON r.term_taxonomy_id = t.term_taxonomy_id INNER JOIN %i AS p ON p.ID = r.object_id
            WHERE t.taxonomy = %s AND p.post_status IN ('publish', 'inherit') AND p.post_password = '' GROUP BY t.term_id",
            $wpdb->term_taxonomy,
            $wpdb->term_relationships,
            $wpdb->posts,
            $taxonomy,
        )), 'ARRAY_A');
        $dates = [];
        foreach (array_map(Stored::list(...), Stored::list($rows)) as $row) {
            $dates[Stored::number($row['term'] ?? null)] = self::moment(Stored::text($row['modified'] ?? null));
        }

        return $dates;
    }

    /** As the web writes it; an empty text for no date. */
    public static function moment(string $gmt): string
    {
        return $gmt === '' || str_starts_with($gmt, '0000') ? '' : CurrentPage::moment($gmt);
    }
}

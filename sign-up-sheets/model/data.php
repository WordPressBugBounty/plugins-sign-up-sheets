<?php

/**
 * Database queries and actions
 *
 * @deprecated this class is deprecated.  Common methods should be moved to Base, everything else moved to proper model classes.
 */

namespace FDSUS\Model;

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

use FDSUS\Id;
use FDSUS\Utils;
use WP_Error;
use wpdb;

/**
 * @deprecated Use Base class for common methods or proper model classes for specific functionality
 */
class Data extends Base
{
    public $err;

    public $prefix = 'dlssus';

    public function __construct()
    {
        parent::__construct();
    }

    /**
     * Get v2.0 item count
     *
     * @return array|null|object|void
     */
    public function getV20ItemCount()
    {
        $hasCategoriesSql = "SELECT count(*)
            FROM information_schema.TABLES
            WHERE (TABLE_SCHEMA = '" . DB_NAME . "') AND (TABLE_NAME = '{$this->wpdb->prefix}dls_sus_categories')";
        $hasCategories = (int)$this->wpdb->get_var($hasCategoriesSql);
        $sql = "SELECT
            (SELECT COUNT(id) FROM {$this->wpdb->prefix}dls_sus_sheets) AS sheets,
            (SELECT COUNT(id) FROM {$this->wpdb->prefix}dls_sus_tasks) AS tasks,
            (SELECT COUNT(id) FROM {$this->wpdb->prefix}dls_sus_signups) AS signups
        ";
        if ($hasCategories > 0) {
            $sql .= ", (SELECT COUNT(id) FROM {$this->wpdb->prefix}dls_sus_categories) AS categories";
        }
        return $this->wpdb->get_row($sql);
    }

    /**
     * Get term meta (based on get_metadata('term', ...))
     *
     * @since 2.1
     *
     * @param int $termId
     * @param string $metaKey
     * @param bool $single
     * @return string|array Single metadata value, or array of values
     * @todo update to be able to use core termmeta functions for WP v4.4+
     */
    public function getTermMeta($termId, $metaKey = '', $single = false)
    {
        $metaType = Id::PREFIX . '_term';

        $metaCache = wp_cache_get($termId, $metaType . '_meta');

        if (!$metaCache) {
            $metaCache = $this->updateTermMetaCache(array($termId));
            $metaCache = $metaCache[$termId];
        }

        if (!$metaKey) {
            return $metaCache;
        }

        if (isset($metaCache[$metaKey])) {
            if ($single) {
                return Utils::safeMaybeUnserialize($metaCache[$metaKey][0]);
            } else {
                $values = array();
                foreach ($metaCache[$metaKey] as $value) {
                    $values[] = Utils::safeMaybeUnserialize($value);
                }
                return $values;
            }
        }

        if ($single) {
            return '';
        } else {
            return array();
        }
    }

    /**
     * Update Terms Meta (based on update_post_meta)
     *
     * @since 2.1
     *
     * @param int $termId
     * @param $metaKey
     * @param $metaValue
     * @param $prevValue
     *
     * @return int|WP_Error|bool Returns meta_id if the meta doesn't exist, otherwise
     *                  returns true on success and false on failure. NOTE: If
     *                  the meta_value passed to this function is the same as
     *                  the value that is already in the database, this
     *                  function returns false.
     * @todo update to be able to use core termmeta functions for WP v4.4+
     */
    public function updateTermMeta($termId, $metaKey, $metaValue, $prevValue = null)
    {
        $metaType = Id::PREFIX . '_term';
        $table = $this->wpdb->prefix . Id::PREFIX . '_termmeta';

        $column = sanitize_key('term_id');

        // expected_slashed ($metaKey)
        $metaKey = wp_unslash($metaKey);
        $passed_value = $metaValue;
        $metaValue = wp_unslash($metaValue);
        $metaValue = sanitize_meta($metaKey, $metaValue, 'term');

        // Add if new
        $meta_ids = $this->wpdb->get_col($this->wpdb->prepare("SELECT meta_id FROM $table WHERE meta_key = %s AND $column = %d", $metaKey, $termId));
        if (empty($meta_ids)) {
            return $this->addTermMeta($termId, $metaKey, $passed_value);
        }

        // Compare existing value to new value if no prev value given and the key exists only once.
        if (empty($prevValue)) {
            $old_value = $this->getTermMeta($termId, $metaKey);
            if (count($old_value) == 1) {
                if ($old_value[0] === $metaValue) {
                    return false;
                }
            }
        }

        $metaValue = maybe_serialize($metaValue);

        $data = compact('metaValue');
        $where = array($column => $termId, 'meta_key' => $metaKey);

        if (!empty($prevValue)) {
            $prevValue = maybe_serialize($prevValue);
            $where['meta_value'] = $prevValue;
        }

        $result = $this->wpdb->update($table, $data, $where);
        if (!$result) {
            return false;
        }

        wp_cache_delete($termId, $metaType . '_meta');

        return $result;
    }

    /**
     * Add term meta
     *
     * @since 2.1
     *
     * @param int $termId
     * @param string $metaKey
     * @param mixed $metaValue
     * @param bool $unique
     * @return bool|int
     * @todo update to be able to use core termmeta functions for WP v4.4+
     */
    public function addTermMeta($termId, $metaKey, $metaValue, $unique = false)
    {
        $table = $this->wpdb->prefix . Id::PREFIX . '_termmeta';

        if (
            $unique && $this->wpdb->get_var($this->wpdb->prepare(
                "SELECT COUNT(*) FROM $table WHERE meta_key = %s AND term_id = %d",
                $metaKey,
                $termId
            ))
        ) {
            return false;
        }

        $result = $this->wpdb->insert($table, array(
            'term_id' => $termId,
            'meta_key' => $metaKey,
            'meta_value' => $metaValue,
        ));

        if (!$result) {
            return false;
        }

        $mid = (int)$this->wpdb->insert_id;
        return $mid;
    }

    /**
     * Update the custom metadata cache for SUS terms.
     * Based on update_meta_cache()
     *
     * @since 2.1
     *
     * @global wpdb $wpdb WordPress database abstraction object.
     *
     * @param int|array $objectIds Array or comma delimited list of object IDs to update cache for
     * @return array|false Metadata cache for the specified objects, or false on failure.
     * @todo update to be able to use core termmeta functions for WP v4.4+
     */
    public function updateTermMetaCache($objectIds)
    {
        global $wpdb;
        $table = $this->wpdb->prefix . Id::PREFIX . '_termmeta';
        $metaType = Id::PREFIX . '_term';

        if (!$objectIds) {
            return false;
        }

        if (!is_array($objectIds)) {
            $objectIds = preg_replace('|[^0-9,]|', '', $objectIds);
            $objectIds = explode(',', $objectIds);
        }

        $objectIds = array_map('intval', $objectIds);

        $cacheKey = $metaType . '_meta';
        $ids = array();
        $cache = array();
        foreach ($objectIds as $id) {
            $cachedObject = wp_cache_get($id, $cacheKey);
            if (false === $cachedObject) {
                $ids[] = $id;
            } else {
                $cache[$id] = $cachedObject;
            }
        }

        if (empty($ids)) {
            return $cache;
        }

        // Get meta info
        $id_list = join(',', $ids);
        $metaList = $wpdb->get_results("
          SELECT term_id, meta_key, meta_value
          FROM $table
          WHERE meta_id IN ($id_list)
          ORDER BY meta_id ASC
        ", ARRAY_A);

        if (!empty($metaList)) {
            foreach ($metaList as $metarow) {
                $mpid = intval($metarow['term_id']);
                $mkey = $metarow['meta_key'];
                $mval = $metarow['meta_value'];

                // Force subkeys to be array type:
                if (!isset($cache[$mpid]) || !is_array($cache[$mpid])) {
                    $cache[$mpid] = array();
                }
                if (!isset($cache[$mpid][$mkey]) || !is_array($cache[$mpid][$mkey])) {
                    $cache[$mpid][$mkey] = array();
                }

                // Add a value to the current pid/key:
                $cache[$mpid][$mkey][] = $mval;
            }
        }

        foreach ($ids as $id) {
            if (!isset($cache[$id])) {
                $cache[$id] = array();
            }
            wp_cache_add($id, $cache[$id], $cacheKey);
        }

        return $cache;
    }

    /**
     * Build WP_Error
     *
     * @param string $code
     * @param string $message
     *
     * @return WP_Error
     */
    public function err($code, $message)
    {
        if (! empty($this->err) && is_wp_error($this->err)) {
            $this->err->add($code, $message);
        } else {
            $this->err = new WP_Error($code, $message);
        }

        return $this->err;
    }
}

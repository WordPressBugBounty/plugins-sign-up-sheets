<?php

/**
 * Task Controller
 */

namespace FDSUS\Controller;

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

use FDSUS\Model\Capabilities;
use FDSUS\Model\Sheet as SheetModel;
use FDSUS\Model\Task as TaskModel;

class Task extends PostTypeBase
{
    public function __construct()
    {
        $this->postType = TaskModel::POST_TYPE;

        add_action('init', array(&$this, 'addPostType'), 0);
        add_filter('wpseo_indexable_excluded_post_types', array(&$this, 'excludeFromYoastIndexables'));

        parent::__construct();
    }

    /**
     * Add custom post type
     */
    public function addPostType()
    {
        $args = array(
            'labels' => $this->getPostTypeLabels(TaskModel::getName(true), TaskModel::getName()),
            'hierarchical'        => false,
            'supports'            => array(
                'title',
                'editor',
                'author',
            ),
            'public'              => true,
            'show_ui'             => false,
            'show_in_menu'        => false,
            'show_in_nav_menus'   => false,
            'publicly_queryable'  => false,
            'exclude_from_search' => true,
            'has_archive'         => TaskModel::getBaseSlug(),
            'query_var'           => true,
            'can_export'          => true,
            'rewrite'             => array('slug' => TaskModel::getBaseSlug()),
            'capability_type'     => SheetModel::POST_TYPE,
            // Without this, create_posts falls back to edit_posts, which read-only Viewers hold
            'capabilities'        => array('create_posts' => (new Capabilities(SheetModel::POST_TYPE))->get('create_posts')),
        );
        register_post_type(TaskModel::POST_TYPE, $args);
    }

    /**
     * Keep tasks out of Yoast SEO indexables. Tasks have no public page of their own,
     * and building one per task makes copying large sheets much slower.
     *
     * @param string[] $postTypes
     *
     * @return string[]
     */
    public function excludeFromYoastIndexables($postTypes)
    {
        $postTypes[] = TaskModel::POST_TYPE;

        return $postTypes;
    }
}

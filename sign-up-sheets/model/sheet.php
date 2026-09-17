<?php

/**
 * Sheet Model
 */

namespace FDSUS\Model;

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

use FDSUS\Id;
use WP_Post;

if (Id::isPro() && class_exists('FDSUSPRO\Model\Pro\Sheet')) {
    class SheetParent extends \FDSUSPRO\Model\Pro\Sheet
    {
    }
} else {
    class SheetParent extends SheetBase
    {
    }
}

class Sheet extends SheetParent
{
    /**
     * Constructor
     *
     * @param int|WP_Post $id
     * @param bool        $tryV20First try getting by the old v2.0 ID first
     */
    public function __construct($id, $tryV20First = false)
    {
        parent::__construct($id, $tryV20First);
    }
}

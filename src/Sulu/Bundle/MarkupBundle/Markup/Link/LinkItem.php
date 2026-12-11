<?php

/*
 * This file is part of Sulu.
 *
 * (c) Sulu GmbH
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Sulu\Bundle\MarkupBundle\Markup\Link;

/**
 * Represents a single link.
 */
class LinkItem
{
    /**
     * @param string $id
     * @param string $url
     * @param string $title
     * @param bool $published
     */
    public function __construct(
        private $id,
        private $title,
        private $url,
        private $published,
    ) {
    }

    /**
     * Returns id.
     *
     * @return string
     */
    public function getId()
    {
        return $this->id;
    }

    /**
     * Returns title.
     *
     * @return string
     */
    public function getTitle()
    {
        return $this->title;
    }

    /**
     * Returns url.
     *
     * @return string
     */
    public function getUrl()
    {
        return $this->url;
    }

    /**
     * Indicates published state of link.
     *
     * @return bool
     */
    public function isPublished()
    {
        return $this->published;
    }
}

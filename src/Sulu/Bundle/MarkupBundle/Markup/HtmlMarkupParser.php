<?php

/*
 * This file is part of Sulu.
 *
 * (c) Sulu GmbH
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Sulu\Bundle\MarkupBundle\Markup;

use Sulu\Bundle\MarkupBundle\Tag\TagRegistryInterface;

/**
 * Parses html content and replaces special tags.
 */
class HtmlMarkupParser implements MarkupParserInterface
{
    public function __construct(
        private TagRegistryInterface $tagRegistry,
        private TagExtractorInterface $tagExtractor,
    ) {
    }

    public function parse($content, $locale)
    {
        if (0 === $this->tagExtractor->count($content)) {
            return $content;
        }

        $parsedContent = $content;
        $tagMatchGroups = $this->tagExtractor->extract($content);
        foreach ($tagMatchGroups as $tagMatchGroup) {
            $tags = $this->tagRegistry->getTag($tagMatchGroup->getTagName(), 'html', $tagMatchGroup->getNamespace())
                ->parseAll($tagMatchGroup->getTags(), $locale);

            $parsedContent = \str_replace(\array_keys($tags), \array_values($tags), $parsedContent);
        }

        if ($parsedContent === $content) {
            // the remaining tags cannot be replaced, e.g. because they are json encoded or not closed
            return $content;
        }

        return $this->parse($parsedContent, $locale);
    }

    public function validate($content, $locale)
    {
        if (0 === $this->tagExtractor->count($content)) {
            return [];
        }

        $result = [];
        $tagMatchGroups = $this->tagExtractor->extract($content);
        foreach ($tagMatchGroups as $tagMatchGroup) {
            $tags = $this->tagRegistry->getTag($tagMatchGroup->getTagName(), 'html', $tagMatchGroup->getNamespace())
                ->validateAll($tagMatchGroup->getTags(), $locale);

            $result = \array_merge($result, $tags);
        }

        return $result;
    }
}

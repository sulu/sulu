<?php

/*
 * This file is part of Sulu.
 *
 * (c) Sulu GmbH
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace Sulu\Bundle\AdminBundle\Exception;

/**
 * An instance of this exception signals that no view with given name was found.
 */
class ViewNotFoundException extends \Exception
{
    /** @param array<string> $availableViews */
    public function __construct(private string $view, ?array $availableViews = null)
    {
        $message = \sprintf('The view with the name "%s" does not exist.', $view);

        if (\is_array($availableViews)) {
            $message .= " available views:\n" . \implode(
                "\n",
                \array_map(fn (string $name): string => '"' . $name . '"', $availableViews)
            );
        }
        parent::__construct($message);

        $this->view = $view;
    }

    public function getView(): string
    {
        return $this->view;
    }
}

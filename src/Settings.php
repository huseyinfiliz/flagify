<?php

/*
 * This file is part of huseyinfiliz/flagify.
 *
 * Copyright (c) Huseyin Filiz.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace huseyinfiliz\Flagify;

use Flarum\Settings\SettingsRepositoryInterface;

class Settings
{
    public const THRESHOLD = 'huseyinfiliz-flagify.threshold';
    public const LEGACY_THRESHOLD = 'huseyinfiliz.flagify.threshold';
    public const ACTION_MODE = 'huseyinfiliz-flagify.action_mode';
    public const FIRST_POST_BEHAVIOR = 'huseyinfiliz-flagify.first_post_behavior';
    public const AUTO_RESTORE_ON_DISMISS = 'huseyinfiliz-flagify.auto_restore_on_dismiss';

    public const MODE_HIDE = 'hide';
    public const MODE_WARN = 'warn';

    public const FIRST_POST_HIDE_DISCUSSION = 'hide_discussion';
    public const FIRST_POST_HIDE_POST_ONLY = 'hide_post_only';
    public const FIRST_POST_EXEMPT = 'exempt';

    public const DEFAULT_THRESHOLD = 3;

    public function __construct(
        protected SettingsRepositoryInterface $settings
    ) {
    }

    public function threshold(): int
    {
        $value = $this->settings->get(self::THRESHOLD);

        if ($value === null || $value === '') {
            $value = $this->settings->get(self::LEGACY_THRESHOLD);
        }

        if ($value === null || $value === '') {
            return self::DEFAULT_THRESHOLD;
        }

        return max(1, (int) $value);
    }

    public function actionMode(): string
    {
        $value = $this->settings->get(self::ACTION_MODE, self::MODE_HIDE);

        return in_array($value, [self::MODE_HIDE, self::MODE_WARN], true)
            ? $value
            : self::MODE_HIDE;
    }

    public function firstPostBehavior(): string
    {
        $value = $this->settings->get(self::FIRST_POST_BEHAVIOR, self::FIRST_POST_HIDE_DISCUSSION);

        return in_array($value, [
            self::FIRST_POST_HIDE_DISCUSSION,
            self::FIRST_POST_HIDE_POST_ONLY,
            self::FIRST_POST_EXEMPT,
        ], true)
            ? $value
            : self::FIRST_POST_HIDE_DISCUSSION;
    }

    public function autoRestoreOnDismiss(): bool
    {
        $value = $this->settings->get(self::AUTO_RESTORE_ON_DISMISS);

        if ($value === null) {
            return true;
        }

        return (bool) $value;
    }
}

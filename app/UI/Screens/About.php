<?php

namespace App\UI\Screens;

use Idei\Usim\Components\Button;
use Idei\Usim\Components\Container;
use Idei\Usim\Components\Label;
use Idei\Usim\Enums\Visibility;
use Idei\Usim\Screen;
use Idei\Usim\UI;
use Idei\Usim\ValueObjects\Size;
use Idei\Usim\ValueObjects\Spacing;

class About extends Screen
{
    public static Visibility $visibility = Visibility::PUBLIC;

    public const string VERSION = '5.4.0';

    private const int MAX_WIDTH = 640;

    protected Label $lbl_title;
    protected Label $lbl_message;
    protected Button $close_button;

    protected function buildBaseUI(Container $container, ...$params): void
    {
        $wrapper = UI::container()
            ->card()
            ->padding(Spacing::px(16))
            ->centerHorizontal()
            ->maxWidth(Size::px(self::MAX_WIDTH));

        $wrapper->add(
            $this->lbl_title
                ->text(t('screens.about.title'))
                ->center()
                ->style('h3')
        );

        $wrapper->add(
            $this->lbl_message
                ->html('about.about', ['version' => self::VERSION])
                ->style('p')
        );

        $wrapper->add(
            $this->close_button
                ->label(t('screens.about.close'))
                ->style('primary')
                ->action('close_modal')
        );

        $container->add($wrapper);
    }

    public function onCloseModal(array $params): void
    {
        $this->closeModal();
    }
}

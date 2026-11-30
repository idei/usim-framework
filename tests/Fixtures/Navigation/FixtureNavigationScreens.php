<?php

declare(strict_types=1);

namespace Tests\Fixtures\Navigation\Screens {

    use Idei\Usim\Components\Container;
    use Idei\Usim\Layout\AbstractLayout;
    use Idei\Usim\Screen;

    class Home extends Screen
    {
        public static function getMenuLabel(): string
        {
            return 'Home';
        }

        public static function getMenuIcon(): ?string
        {
            return '🏠';
        }

        public static function checkAccess(): array
        {
            return ['allowed' => true];
        }

        protected function buildBaseUI(Container $container, ...$params): void {}
    }

    class About extends Screen
    {
        public static function getMenuLabel(): string
        {
            return 'About';
        }

        public static function getMenuIcon(): ?string
        {
            return '';
        }

        public static function checkAccess(): array
        {
            return ['allowed' => true];
        }

        protected function buildBaseUI(Container $container, ...$params): void {}
    }

    class HiddenScreen extends Screen
    {
        public static bool $showInMenu = false;

        public static function checkAccess(): array
        {
            return ['allowed' => true];
        }

        protected function buildBaseUI(Container $container, ...$params): void {}
    }

    class KioskOnlyScreen extends Screen
    {
        public static ?string $layout = null;

        public static function checkAccess(): array
        {
            return ['allowed' => true];
        }

        protected function buildBaseUI(Container $container, ...$params): void {}
    }

    class DummyLayout extends AbstractLayout
    {
        public static function checkAccess(): array
        {
            return ['allowed' => true];
        }

        protected function buildBaseUI(Container $container, ...$params): void {}
    }

    class MenuStub extends Screen
    {
        public static function checkAccess(): array
        {
            return ['allowed' => true];
        }

        protected function buildBaseUI(Container $container, ...$params): void {}
    }

    class SampleDialog extends Screen
    {
        public static function checkAccess(): array
        {
            return ['allowed' => true];
        }

        protected function buildBaseUI(Container $container, ...$params): void {}
    }

    class BrokenAccessScreen extends Screen
    {
        public static function checkAccess(): array
        {
            throw new \RuntimeException('Auth service unavailable');
        }

        protected function buildBaseUI(Container $container, ...$params): void {}
    }
}

namespace Tests\Fixtures\Navigation\Screens\Catalog {

    use Idei\Usim\Components\Container;
    use Idei\Usim\Screen;

    class CategoryManager extends Screen
    {
        public static ?int $menuOrder = 30;

        public static ?string $menuIcon = 'folder';

        public static function getMenuLabel(): string
        {
            return 'Categories';
        }

        public static function checkAccess(): array
        {
            return ['allowed' => true];
        }

        protected function buildBaseUI(Container $container, ...$params): void {}
    }

    class ProductManager extends Screen
    {
        public static ?string $menuIcon = '🛍️';

        public static function getMenuLabel(): string
        {
            return 'Products';
        }

        public static function checkAccess(): array
        {
            return ['allowed' => true];
        }

        protected function buildBaseUI(Container $container, ...$params): void {}
    }

    class TagManager extends Screen
    {
        public static bool $allowAccess = false;

        public static function getMenuLabel(): string
        {
            return 'Tags';
        }

        public static function getMenuIcon(): ?string
        {
            return 'screens.catalog.tag_manager.icon';
        }

        public static function checkAccess(): array
        {
            return ['allowed' => self::$allowAccess];
        }

        protected function buildBaseUI(Container $container, ...$params): void {}
    }
}

namespace Tests\Fixtures\Navigation\Screens\Catalog\Pricing {

    use Idei\Usim\Components\Container;
    use Idei\Usim\Screen;

    class DiscountManager extends Screen
    {
        public static function getMenuLabel(): string
        {
            return 'Discounts';
        }

        public static function getMenuIcon(): ?string
        {
            return '🏷️';
        }

        public static function checkAccess(): array
        {
            return ['allowed' => true];
        }

        protected function buildBaseUI(Container $container, ...$params): void {}
    }
}

namespace Tests\Fixtures\Navigation\Screens\Admin {

    use Idei\Usim\Components\Container;
    use Idei\Usim\Screen;

    class SecretConsole extends Screen
    {
        public static bool $allowAccess = false;

        public static function getMenuLabel(): string
        {
            return 'Secret Console';
        }

        public static function checkAccess(): array
        {
            return ['allowed' => self::$allowAccess];
        }

        protected function buildBaseUI(Container $container, ...$params): void {}
    }
}

namespace Tests\Fixtures\Navigation\Screens\Auth {

    use Idei\Usim\Components\Container;
    use Idei\Usim\Screen;

    class Login extends Screen
    {
        public static function checkAccess(): array
        {
            return ['allowed' => true];
        }

        protected function buildBaseUI(Container $container, ...$params): void {}
    }
}

<?php
/**
 * DISCLAIMER
 *
 * Do not edit or add to this file if you wish to upgrade Smile ElasticSuite to newer
 * versions in the future.
 *
 * @category  Smile
 * @package   Smile\ElasticsuiteCore
 * @author    Vadym Honcharuk <vahonc@smile.fr>
 * @copyright 2026 Smile
 * @license   Open Software License ("OSL") v. 3.0
 */
namespace Smile\ElasticsuiteCore\Test\Unit\Plugin\Backend\Block;

use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\DataProvider;
use Magento\Backend\Block\AnchorRenderer;
use Magento\Backend\Model\Menu\Item;
use Magento\Framework\Escaper;
use PHPUnit\Framework\TestCase;
use Smile\ElasticsuiteCore\Plugin\Backend\Block\AnchorRendererPlugin;

/**
 * Unit test for {@see AnchorRendererPlugin}.
 *
 * @category Smile
 * @package  Smile\ElasticsuiteCore
 * @author   Vadym Honcharuk <vahonc@smile.fr>
 */
#[AllowMockObjectsWithoutExpectations]
class AnchorRendererPluginTest extends TestCase
{
    /**
     * Group title, as rendered by AnchorRenderer.
     */
    private const GROUP_TITLE = '<strong class="submenu-group-title" role="presentation"><span>Cascade Search</span></strong>';

    /**
     * Inactive entry link, as rendered by AnchorRenderer.
     */
    private const ENTRY = '<a href="https://example.test/admin/explain/" '
        . '  class=""><span>Explain results</span></a>';

    /**
     * Active entry link with a tooltip, as rendered by AnchorRenderer.
     */
    private const ACTIVE_ENTRY = '<a href="https://example.test/admin/explain/"  title="Tooltip" '
        . 'class="_active"><span>Explain results</span></a>';

    /**
     * Test the markup returned for the configured and unconfigured menu items.
     *
     * @dataProvider renderAnchorDataProvider
     *
     * @param string $itemId   Menu item id.
     * @param string $rendered Markup rendered by AnchorRenderer.
     * @param string $expected Expected markup.
     *
     * @return void
     */
    #[DataProvider('renderAnchorDataProvider')]
    public function testAfterRenderAnchor(string $itemId, string $rendered, string $expected): void
    {
        $plugin = new AnchorRendererPlugin(
            $this->getEscaper(),
            ['Vendor_Module::group' => 'es-premium__gem', 'Vendor_Module::entry' => ' es-premium__gem other ']
        );

        $this->assertSame(
            $expected,
            $plugin->afterRenderAnchor(
                $this->createMock(AnchorRenderer::class),
                $rendered,
                false,
                $this->getMenuItem($itemId),
                1
            )
        );
    }

    /**
     * Data provider for testAfterRenderAnchor.
     *
     * @return array
     */
    public static function renderAnchorDataProvider(): array
    {
        return [
            'group title' => [
                'Vendor_Module::group',
                self::GROUP_TITLE,
                '<strong class="submenu-group-title es-premium__gem" role="presentation"><span>Cascade Search</span></strong>',
            ],
            'inactive entry' => [
                'Vendor_Module::entry',
                self::ENTRY,
                '<a href="https://example.test/admin/explain/"   class="es-premium__gem other"><span>Explain results</span></a>',
            ],
            'active entry with tooltip' => [
                'Vendor_Module::entry',
                self::ACTIVE_ENTRY,
                '<a href="https://example.test/admin/explain/"  title="Tooltip" '
                . 'class="_active es-premium__gem other"><span>Explain results</span></a>',
            ],
            'unconfigured group title' => ['Vendor_Module::other', self::GROUP_TITLE, self::GROUP_TITLE],
            'unconfigured entry'       => ['Vendor_Module::other', self::ACTIVE_ENTRY, self::ACTIVE_ENTRY],
            'empty group title'        => ['Vendor_Module::group', '', ''],
            'unexpected markup'        => [
                'Vendor_Module::entry',
                '<div class=""><span>X</span></div>',
                '<div class=""><span>X</span></div>',
            ],
        ];
    }

    /**
     * Without any configured class, the plugin must not touch the markup.
     *
     * @return void
     */
    public function testNoConfiguredClasses(): void
    {
        $plugin = new AnchorRendererPlugin($this->getEscaper());

        $this->assertSame(
            self::ENTRY,
            $plugin->afterRenderAnchor(
                $this->createMock(AnchorRenderer::class),
                self::ENTRY,
                false,
                $this->getMenuItem('Vendor_Module::entry'),
                2
            )
        );
    }

    /**
     * Escaper mock returning its input unchanged.
     *
     * @return Escaper
     */
    private function getEscaper(): Escaper
    {
        $escaper = $this->createMock(Escaper::class);
        $escaper->method('escapeHtmlAttr')->willReturnArgument(0);

        return $escaper;
    }

    /**
     * Menu item mock.
     *
     * @param string $itemId Menu item id.
     *
     * @return Item
     */
    private function getMenuItem(string $itemId): Item
    {
        $menuItem = $this->createMock(Item::class);
        $menuItem->method('getId')->willReturn($itemId);

        return $menuItem;
    }
}

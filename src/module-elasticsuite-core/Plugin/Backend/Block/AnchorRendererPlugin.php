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
namespace Smile\ElasticsuiteCore\Plugin\Backend\Block;

use Magento\Backend\Block\AnchorRenderer;
use Magento\Backend\Model\Menu\Item;
use Magento\Framework\Escaper;

/**
 * Adds configured CSS classes to the rendered admin menu items.
 *
 * The menu.xml schema does not allow any CSS class on a menu item. This plugin reads a map of
 * menu item id => CSS class(es), injected through di.xml by any module, and adds the class to
 * the element rendered for the item: the group title (<strong class="submenu-group-title">)
 * or the entry link (<a>). The rendered markup is returned unchanged when no class is configured
 * for the item or when it is not the expected one.
 *
 * @category Smile
 * @package  Smile\ElasticsuiteCore
 * @author   Vadym Honcharuk <vahonc@smile.fr>
 */
class AnchorRendererPlugin
{
    /**
     * Opening of a menu group title, as rendered by AnchorRenderer.
     */
    private const GROUP_TITLE_OPENING = '<strong class="submenu-group-title"';

    /**
     * Class attribute of a menu entry link, as rendered by AnchorRenderer: always right before the label span.
     */
    private const ENTRY_CLASS_PATTERN = '/ class="([^"]*)"><span>/';

    /**
     * @var Escaper
     */
    private $escaper;

    /**
     * @var string[]
     */
    private $menuItemCssClasses;

    /**
     * Constructor.
     *
     * @param Escaper  $escaper            Escaper.
     * @param string[] $menuItemCssClasses CSS class(es) to add, by menu item id.
     */
    public function __construct(Escaper $escaper, array $menuItemCssClasses = [])
    {
        $this->escaper            = $escaper;
        $this->menuItemCssClasses = $menuItemCssClasses;
    }

    /**
     * Add the configured CSS class(es) to the rendered menu item.
     *
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     *
     * @param AnchorRenderer $subject    Anchor renderer.
     * @param string         $result     Rendered menu item.
     * @param Item|false     $activeItem Active menu item.
     * @param Item           $menuItem   Rendered menu item.
     * @param int            $level      Menu item level.
     *
     * @return string
     */
    public function afterRenderAnchor(AnchorRenderer $subject, $result, $activeItem, Item $menuItem, $level)
    {
        $cssClass = trim((string) ($this->menuItemCssClasses[$menuItem->getId()] ?? ''));

        if ($cssClass === '' || !is_string($result)) {
            return $result;
        }

        $cssClass = $this->escaper->escapeHtmlAttr($cssClass);

        if (strpos($result, self::GROUP_TITLE_OPENING) === 0) {
            return substr_replace(
                $result,
                rtrim(self::GROUP_TITLE_OPENING, '"') . ' ' . $cssClass . '"',
                0,
                strlen(self::GROUP_TITLE_OPENING)
            );
        }

        if (strpos($result, '<a ') === 0) {
            return preg_replace_callback(
                self::ENTRY_CLASS_PATTERN,
                function ($matches) use ($cssClass) {
                    return ' class="' . trim($matches[1] . ' ' . $cssClass) . '"><span>';
                },
                $result,
                1
            ) ?? $result;
        }

        return $result;
    }
}

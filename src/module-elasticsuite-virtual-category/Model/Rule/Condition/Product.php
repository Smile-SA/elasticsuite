<?php
/**
 * DISCLAIMER
 *
 * Do not edit or add to this file if you wish to upgrade Smile ElasticSuite to newer
 * versions in the future.
 *
 * @category  Smile
 * @package   Smile\ElasticsuiteVirtualCategory
 * @author    Aurelien FOUCRET <aurelien.foucret@smile.fr>
 * @copyright 2020 Smile
 * @license   Open Software License ("OSL") v. 3.0
 */
namespace Smile\ElasticsuiteVirtualCategory\Model\Rule\Condition;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\ObjectManager;
use Magento\Framework\Exception\NoSuchEntityException;
use Smile\ElasticsuiteCatalogRule\Model\Rule\Condition\Product\SpecialAttributesProvider;
use Smile\ElasticsuiteCore\Search\Request\QueryInterface;
use Smile\ElasticsuiteVirtualCategory\Helper\Config as VirtualCategoryConfig;
use Smile\ElasticsuiteVirtualCategory\Model\Rule as VirtualCategoryRule;
use Smile\ElasticsuiteVirtualCategory\Model\Rule\DependencyCollector;
use Smile\ElasticsuiteVirtualCategory\Model\RuleFactory;

/**
 * Product search rule condition.
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 *
 * @category Smile
 * @package  Smile\ElasticsuiteVirtualCategory
 * @author   Aurelien FOUCRET <aurelien.foucret@smile.fr>
 */
class Product extends \Smile\ElasticsuiteCatalogRule\Model\Rule\Condition\Product
{
    /**
     * @var \Smile\ElasticsuiteCore\Search\Request\Query\QueryFactory
     */
    private $queryFactory;

    /**
     * @var VirtualCategoryConfig
     */
    private $virtualCategoryConfig;

    /**
     * @var DependencyCollector
     */
    private $dependencyCollector;

    /**
     * @var RuleFactory
     */
    private $ruleFactory;

    /**
     * @var VirtualCategoryRule|null
     */
    private $categoryQueryRule = null;

    /**
     * Constructor.
     * @SuppressWarnings(PHPMD.ExcessiveParameterList)
     *
     * @param \Magento\Rule\Model\Condition\Context                                     $context                   Rule context.
     * @param \Magento\Backend\Helper\Data                                              $backendData               Admin helper.
     * @param \Magento\Eav\Model\Config                                                 $config                    EAV config.
     * @param \Smile\ElasticsuiteCatalogRule\Model\Rule\Condition\Product\AttributeList $attributeList             Product search rule
     *                                                                                                             attribute list.
     * @param \Smile\ElasticsuiteCatalogRule\Model\Rule\Condition\Product\QueryBuilder  $queryBuilder              Product search rule
     *                                                                                                             query builder.
     * @param \Magento\Catalog\Model\ProductFactory                                     $productFactory            Product factory.
     * @param \Magento\Catalog\Api\ProductRepositoryInterface                           $productRepository         Product repository.
     * @param \Magento\Catalog\Model\ResourceModel\Product                              $productResource           Product resource model.
     * @param \Magento\Eav\Model\ResourceModel\Entity\Attribute\Set\Collection          $attrSetCollection         Attribute set collection.
     * @param \Magento\Framework\Locale\FormatInterface                                 $localeFormat              Locale format.
     * @param SpecialAttributesProvider                                                 $specialAttributesProvider Special attributes
     *                                                                                                             provider.
     * @param ScopeConfigInterface                                                      $scopeConfig               Scope configuration.
     * @param \Smile\ElasticsuiteCore\Search\Request\Query\QueryFactory                 $queryFactory              Search query factory.
     * @param array                                                                     $data                      Additional data.
     * @param VirtualCategoryConfig|null                                                $virtualCategoryConfig     Virtual category
     *                                                                                                             configuration.
     * @param DependencyCollector|null                                                  $dependencyCollector       Virtual rules dependency
     *                                                                                                             collector.
     * @param RuleFactory|null                                                          $ruleFactory               Virtual category rule
     *                                                                                                             factory.
     */
    public function __construct(
        \Magento\Rule\Model\Condition\Context $context,
        \Magento\Backend\Helper\Data $backendData,
        \Magento\Eav\Model\Config $config,
        \Smile\ElasticsuiteCatalogRule\Model\Rule\Condition\Product\AttributeList $attributeList,
        \Smile\ElasticsuiteCatalogRule\Model\Rule\Condition\Product\QueryBuilder $queryBuilder,
        \Magento\Catalog\Model\ProductFactory $productFactory,
        \Magento\Catalog\Api\ProductRepositoryInterface $productRepository,
        \Magento\Catalog\Model\ResourceModel\Product $productResource,
        \Magento\Eav\Model\ResourceModel\Entity\Attribute\Set\Collection $attrSetCollection,
        \Magento\Framework\Locale\FormatInterface $localeFormat,
        SpecialAttributesProvider $specialAttributesProvider,
        ScopeConfigInterface $scopeConfig,
        \Smile\ElasticsuiteCore\Search\Request\Query\QueryFactory $queryFactory,
        array $data = [],
        ?VirtualCategoryConfig $virtualCategoryConfig = null,
        ?DependencyCollector $dependencyCollector = null,
        ?RuleFactory $ruleFactory = null
    ) {
        parent::__construct(
            $context,
            $backendData,
            $config,
            $attributeList,
            $queryBuilder,
            $productFactory,
            $productRepository,
            $productResource,
            $attrSetCollection,
            $localeFormat,
            $specialAttributesProvider,
            $scopeConfig,
            $data
        );
        $this->queryFactory = $queryFactory;
        $this->virtualCategoryConfig = $virtualCategoryConfig ?: ObjectManager::getInstance()->get(
            VirtualCategoryConfig::class
        );
        $this->dependencyCollector = $dependencyCollector ?: ObjectManager::getInstance()->get(
            DependencyCollector::class
        );
        $this->ruleFactory = $ruleFactory ?: ObjectManager::getInstance()->get(RuleFactory::class);
    }

    /**
     * Build a search query for the current rule.
     *
     * @param array $excludedCategories Categories excluded of query building (avoid infinite recursion).
     *
     * @return QueryInterface|null
     */
    public function getSearchQuery($excludedCategories = []): ?QueryInterface
    {
        $searchQuery = parent::getSearchQuery();

        if ($this->getAttribute() === 'category_ids') {
            $searchQuery = $this->getCategorySearchQuery($excludedCategories);
        }

        return $searchQuery;
    }

    /**
     * Retrieve value element chooser URL
     *
     * @return string
     */
    public function getValueElementChooserUrl(): string
    {
        $url = parent::getValueElementChooserUrl();

        if ($this->getAttribute() === 'category_ids') {
            $url = $this->getCategoryChooserUrl();
        }

        return $url;
    }

    /**
     * Retrieve a query used to apply category filter rule.
     * @SuppressWarnings(PHPMD.CyclomaticComplexity)
     * @SuppressWarnings(PHPMD.NPathComplexity)
     *
     * @param array $excludedCategories Category excluded from the loading (avoid infinite loop in query
     *                                  building when circular references are present).
     *
     * @return QueryInterface|null
     */
    private function getCategorySearchQuery($excludedCategories): ?QueryInterface
    {
        $categoryIds = [];
        $subQueries  = [];
        $valueArray  = $this->getValue();

        if (is_string($valueArray)) {
            $valueArray = explode(',', str_replace(' ', '', $valueArray));
        }

        // Expansion boundaries are kept: never expanded when used here, they can't cause an infinite recursion.
        $boundaryIds   = $this->virtualCategoryConfig->getVirtualRulesExpansionBoundaries();
        $beingBuiltIds = array_diff(array_intersect($valueArray, $excludedCategories), $boundaryIds);
        $categoryIds   = array_diff($valueArray, $beingBuiltIds);

        foreach ($categoryIds as $categoryId) {
            $subQuery = $this->getCategoryQueryRule()->getEmbeddedCategorySearchQuery($categoryId, $excludedCategories);
            if ($subQuery !== null) {
                $subQueries[] = $subQuery;
            }
        }

        if (!empty($beingBuiltIds)) {
            // Categories whose query is being built can't be expanded (infinite recursion): they are used physical only
            // instead. Leaving them out would widen the rule (eg. "category X and discounted" becoming "discounted").
            // The query then depends on the build in progress.
            $this->dependencyCollector->addTruncation($beingBuiltIds);
            $subQueries[] = $this->getCategoryQueryRule()->getCategoriesPhysicalQuery($beingBuiltIds);
        }

        $query = null;

        if (count($subQueries) === 1) {
            $query = current($subQueries);
        } elseif (count($subQueries) > 1) {
            $query = $this->queryFactory->create(QueryInterface::TYPE_BOOL, ['should' => $subQueries]);
        }

        if ($this->getOperator() === '!()' && ($query !== null)) {
            $query = $this->queryFactory->create(QueryInterface::TYPE_BOOL, ['mustNot' => [$query]]);
        }

        return $query;
    }

    /**
     * Rule instance used to build category sub-queries.
     *
     * In the catalog widget / PageBuilder context, the rule attached to the condition is
     * \Magento\CatalogWidget\Model\Rule, which does not implement getEmbeddedCategorySearchQuery
     * nor getCategoriesPhysicalQuery: the magic getter silently returns null for every category
     * and the category condition is dropped from the search query. Fall back to a lazily created
     * virtual category rule in that case.
     *
     * @return VirtualCategoryRule
     */
    private function getCategoryQueryRule(): VirtualCategoryRule
    {
        $rule = $this->getRule();

        if (!$rule instanceof VirtualCategoryRule) {
            $rule = $this->categoryQueryRule = $this->categoryQueryRule ?? $this->ruleFactory->create();
        }

        return $rule;
    }

    /**
     * Get category chooser Url.
     * Might be contextualised according to current object data, if needed.
     * This will allow the Ajax call to the chooser to transfer current context (especially category_id).
     *
     * @return string
     */
    private function getCategoryChooserUrl(): string
    {
        $url = 'catalog_rule/promo_widget/chooser/attribute/' . $this->getAttribute();

        $chooserUrlParams = [];
        if ($this->getJsFormObject()) {
            $chooserUrlParams['form'] = $this->getJsFormObject();
        }

        $urlParams = $this->getUrlParams();
        if ($urlParams && is_array($urlParams) && isset($urlParams['category_id'])) {
            $chooserUrlParams['category_id'] = $urlParams['category_id'];
        }

        $url = $this->_backendData->getUrl($url, $chooserUrlParams);

        return $url;
    }
}

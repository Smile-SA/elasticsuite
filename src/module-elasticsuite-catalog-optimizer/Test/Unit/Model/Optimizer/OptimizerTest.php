<?php
/**
 * DISCLAIMER
 *
 * Do not edit or add to this file if you wish to upgrade Smile ElasticSuite to newer
 * versions in the future.
 *
 * @category  Smile
 * @package   Smile\ElasticsuiteCatalogOptimizer
 * @author    Vadym Honcharuk <vahonc@smile.fr>
 * @copyright 2026 Smile
 * @license   Open Software License ("OSL") v. 3.0
 */

namespace Smile\ElasticsuiteCatalogOptimizer\Test\Unit\Model;

use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use Magento\Framework\Event\ManagerInterface as EventManager;
use Magento\Framework\Model\Context;
use Magento\Framework\Registry;
use Magento\Framework\Serialize\SerializerInterface;
use Magento\Framework\Stdlib\DateTime\Filter\Date as DateFilter;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Smile\ElasticsuiteCatalogOptimizer\Model\Optimizer;
use Smile\ElasticsuiteCatalogOptimizer\Model\Optimizer\Limitation\IdentitiesFactory;
use Smile\ElasticsuiteCatalogOptimizer\Model\ResourceModel\Optimizer as OptimizerResource;
use Smile\ElasticsuiteCatalogRule\Model\RuleFactory;

/**
 * Unit test for the date fields parsing of {@see Optimizer::beforeSave()}.
 *
 * Covered scenarios:
 * - A date left untouched since the optimizer was loaded (stored as Y-m-d) is not parsed again
 * - A date modified since the optimizer was loaded (admin locale format) is parsed
 * - The dates of a new optimizer (nothing loaded) are parsed
 * - An empty date is removed and not parsed
 *
 * @category Smile
 * @package  Smile\ElasticsuiteCatalogOptimizer
 * @author   Vadym Honcharuk <vahonc@smile.fr>
 */
#[AllowMockObjectsWithoutExpectations]
class OptimizerTest extends TestCase
{
    /**
     * @var DateFilter|MockObject
     */
    private $dateFilter;

    /**
     * {@inheritDoc}
     */
    protected function setUp(): void
    {
        $this->dateFilter = $this->createMock(DateFilter::class);
    }

    /**
     * Test that dates left untouched since the optimizer was loaded are kept as is.
     *
     * @return void
     */
    public function testUnchangedLoadedDatesAreNotParsed(): void
    {
        $this->dateFilter->expects($this->never())->method('filter');

        $optimizer = $this->getLoadedOptimizer(['from_date' => '2026-01-15', 'to_date' => '2026-03-04']);
        $optimizer->setIsActive(false);
        $optimizer->beforeSave();

        $this->assertSame('2026-01-15', $optimizer->getData('from_date'));
        $this->assertSame('2026-03-04', $optimizer->getData('to_date'));
    }

    /**
     * Test that only the date modified since the optimizer was loaded is parsed.
     *
     * @return void
     */
    public function testChangedLoadedDateIsParsed(): void
    {
        $this->dateFilter->expects($this->once())->method('filter')->with('01/20/2026')->willReturn('2026-01-20');

        $optimizer = $this->getLoadedOptimizer(['from_date' => '2026-01-15', 'to_date' => '2026-03-04']);
        $optimizer->setData('from_date', '01/20/2026');
        $optimizer->beforeSave();

        $this->assertSame('2026-01-20', $optimizer->getData('from_date'));
        $this->assertSame('2026-03-04', $optimizer->getData('to_date'));
    }

    /**
     * Test that the dates of a new optimizer are parsed.
     *
     * @return void
     */
    public function testNewOptimizerDatesAreParsed(): void
    {
        $this->dateFilter->expects($this->exactly(2))->method('filter')->willReturnMap(
            [
                ['01/15/2026', '2026-01-15'],
                ['03/04/2026', '2026-03-04'],
            ]
        );

        $optimizer = $this->getOptimizer();
        $optimizer->setData(['from_date' => '01/15/2026', 'to_date' => '03/04/2026']);
        $optimizer->beforeSave();

        $this->assertSame('2026-01-15', $optimizer->getData('from_date'));
        $this->assertSame('2026-03-04', $optimizer->getData('to_date'));
    }

    /**
     * Test that an empty date is removed instead of being parsed.
     *
     * @return void
     */
    public function testEmptyDateIsRemoved(): void
    {
        $this->dateFilter->expects($this->never())->method('filter');

        $optimizer = $this->getLoadedOptimizer(['from_date' => '2026-01-15']);
        $optimizer->setData('from_date', '');
        $optimizer->beforeSave();

        $this->assertFalse($optimizer->hasData('from_date'));
    }

    /**
     * Build an optimizer as loaded from the database (original data set).
     *
     * @param array $data Loaded data.
     *
     * @return Optimizer
     */
    private function getLoadedOptimizer(array $data): Optimizer
    {
        $optimizer = $this->getOptimizer();
        $optimizer->setData(array_merge(['optimizer_id' => 1], $data));
        $optimizer->setOrigData();

        return $optimizer;
    }

    /**
     * Build an optimizer.
     *
     * @return Optimizer
     */
    private function getOptimizer(): Optimizer
    {
        $context = $this->createMock(Context::class);
        $context->method('getEventDispatcher')->willReturn($this->createMock(EventManager::class));
        $resource = $this->createMock(OptimizerResource::class);
        $resource->method('getIdFieldName')->willReturn('optimizer_id');

        return new Optimizer(
            $context,
            $this->createMock(Registry::class),
            $this->createMock(RuleFactory::class),
            $this->dateFilter,
            $this->createMock(SerializerInterface::class),
            $this->createMock(IdentitiesFactory::class),
            $resource
        );
    }
}

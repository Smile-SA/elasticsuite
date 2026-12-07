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

namespace Smile\ElasticsuiteCatalogOptimizer\Test\Unit\Controller\Adminhtml\Optimizer;

use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use Magento\Backend\App\Action\Context;
use Magento\Backend\Model\View\Result\Redirect;
use Magento\Backend\Model\View\Result\RedirectFactory;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Message\ManagerInterface as MessageManager;
use Magento\Ui\Component\MassAction\Filter;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Smile\ElasticsuiteCatalogOptimizer\Api\Data\OptimizerInterface;
use Smile\ElasticsuiteCatalogOptimizer\Api\OptimizerRepositoryInterface;
use Smile\ElasticsuiteCatalogOptimizer\Controller\Adminhtml\Optimizer\MassStatus;
use Smile\ElasticsuiteCatalogOptimizer\Model\ResourceModel\Optimizer\Collection;
use Smile\ElasticsuiteCatalogOptimizer\Model\ResourceModel\Optimizer\CollectionFactory;

/**
 * Mass status test.
 *
 * Covered scenarios:
 * - Disabling / enabling the selected optimizers saves each of them through the repository
 * - An optimizer failing to load (eg. deleted meanwhile) is reported and does not prevent updating the others
 * - An invalid status updates nothing
 * - An empty selection (rejected by the mass action filter) updates nothing
 *
 * @category Smile
 * @package  Smile\ElasticsuiteCatalogOptimizer
 * @author   Vadym Honcharuk <vahonc@smile.fr>
 */
#[AllowMockObjectsWithoutExpectations]
class MassStatusTest extends TestCase
{
    /**
     * @var RequestInterface|MockObject
     */
    private $request;

    /**
     * @var MessageManager|MockObject
     */
    private $messageManager;

    /**
     * @var Redirect|MockObject
     */
    private $redirect;

    /**
     * @var Filter|MockObject
     */
    private $filter;

    /**
     * @var OptimizerRepositoryInterface|MockObject
     */
    private $optimizerRepository;

    /**
     * {@inheritDoc}
     */
    protected function setUp(): void
    {
        $this->request             = $this->createMock(RequestInterface::class);
        $this->messageManager      = $this->createMock(MessageManager::class);
        $this->redirect            = $this->createMock(Redirect::class);
        $this->filter              = $this->createMock(Filter::class);
        $this->optimizerRepository = $this->createMock(OptimizerRepositoryInterface::class);

        $this->redirect->expects($this->once())->method('setPath')->with('*/*/index')->willReturnSelf();
    }

    /**
     * Test that the selected optimizers are disabled and saved.
     *
     * @return void
     */
    public function testDisableSelectedOptimizers(): void
    {
        $this->request->method('getParam')->with('status')->willReturn('0');
        $this->mockSelection([3, 7]);

        $optimizers = [3 => $this->getOptimizerMock(false), 7 => $this->getOptimizerMock(false)];
        $this->optimizerRepository->method('getById')->willReturnCallback(
            function ($optimizerId) use ($optimizers) {
                return $optimizers[$optimizerId];
            }
        );
        $this->optimizerRepository->expects($this->exactly(2))->method('save');

        $this->messageManager->expects($this->never())->method('addErrorMessage');
        $this->messageManager->expects($this->once())->method('addSuccessMessage')
            ->with(__('A total of %1 record(s) have been updated.', 2));

        $this->assertSame($this->redirect, $this->getController()->execute());
    }

    /**
     * Test that an optimizer which cannot be loaded is reported while the other ones are still enabled.
     * (the repository throws a NoSuchEntityException, which is a LocalizedException)
     *
     * @return void
     */
    public function testEnableWithMissingOptimizer(): void
    {
        $this->request->method('getParam')->with('status')->willReturn('1');
        $this->mockSelection([3, 7]);

        $optimizer = $this->getOptimizerMock(true);
        $this->optimizerRepository->method('getById')->willReturnCallback(
            function ($optimizerId) use ($optimizer) {
                if ($optimizerId === 7) {
                    throw new LocalizedException(__('The optimizer %1 no longer exists.', $optimizerId));
                }

                return $optimizer;
            }
        );
        $this->optimizerRepository->expects($this->once())->method('save')->with($optimizer);

        $this->messageManager->expects($this->once())->method('addErrorMessage');
        $this->messageManager->expects($this->once())->method('addSuccessMessage')
            ->with(__('A total of %1 record(s) have been updated.', 1));

        $this->getController()->execute();
    }

    /**
     * Test that an invalid status updates nothing.
     *
     * @return void
     */
    public function testInvalidStatus(): void
    {
        $this->request->method('getParam')->with('status')->willReturn('2');
        $this->filter->expects($this->never())->method('getCollection');
        $this->optimizerRepository->expects($this->never())->method('save');

        $this->messageManager->expects($this->once())->method('addErrorMessage');
        $this->messageManager->expects($this->never())->method('addSuccessMessage');

        $this->getController()->execute();
    }

    /**
     * Test that an empty selection updates nothing.
     *
     * @return void
     */
    public function testEmptySelection(): void
    {
        $this->request->method('getParam')->with('status')->willReturn('0');
        $this->filter->method('getCollection')
            ->willThrowException(new LocalizedException(__('An item needs to be selected. Select and try again.')));
        $this->optimizerRepository->expects($this->never())->method('save');

        $this->messageManager->expects($this->once())->method('addErrorMessage');
        $this->messageManager->expects($this->never())->method('addSuccessMessage');

        $this->getController()->execute();
    }

    /**
     * Make the mass action filter return the given optimizer ids.
     *
     * @param int[] $optimizerIds Selected optimizer ids.
     *
     * @return void
     */
    private function mockSelection(array $optimizerIds): void
    {
        $collection = $this->createMock(Collection::class);
        $collection->method('getAllIds')->willReturn($optimizerIds);
        $this->filter->method('getCollection')->willReturn($collection);
    }

    /**
     * Build an optimizer mock expecting its status to be set once.
     *
     * @param bool $expectedStatus Expected status.
     *
     * @return OptimizerInterface|MockObject
     */
    private function getOptimizerMock(bool $expectedStatus)
    {
        $optimizer = $this->createMock(OptimizerInterface::class);
        $optimizer->expects($this->once())->method('setIsActive')->with($expectedStatus)->willReturnSelf();

        return $optimizer;
    }

    /**
     * Build the controller.
     *
     * @return MassStatus
     */
    private function getController(): MassStatus
    {
        $redirectFactory = $this->createMock(RedirectFactory::class);
        $redirectFactory->method('create')->willReturn($this->redirect);

        $context = $this->createMock(Context::class);
        $context->method('getRequest')->willReturn($this->request);
        $context->method('getMessageManager')->willReturn($this->messageManager);
        $context->method('getResultRedirectFactory')->willReturn($redirectFactory);

        $collectionFactory = $this->createMock(CollectionFactory::class);
        $collectionFactory->method('create')->willReturn($this->createMock(Collection::class));

        return new MassStatus($context, $this->filter, $collectionFactory, $this->optimizerRepository);
    }
}

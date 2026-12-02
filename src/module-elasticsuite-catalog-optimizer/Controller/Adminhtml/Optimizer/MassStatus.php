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

namespace Smile\ElasticsuiteCatalogOptimizer\Controller\Adminhtml\Optimizer;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Backend\Model\View\Result\Redirect;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Ui\Component\MassAction\Filter;
use Smile\ElasticsuiteCatalogOptimizer\Api\OptimizerRepositoryInterface;
use Smile\ElasticsuiteCatalogOptimizer\Model\ResourceModel\Optimizer\CollectionFactory;

/**
 * Optimizer Adminhtml mass status change controller ("Change status > Enable / Disable" grid mass action).
 *
 * @category Smile
 * @package  Smile\ElasticsuiteCatalogOptimizer
 * @author   Vadym Honcharuk <vahonc@smile.fr>
 */
class MassStatus extends Action implements HttpPostActionInterface
{
    /**
     * Authorization level of a basic admin session.
     */
    const ADMIN_RESOURCE = 'Smile_ElasticsuiteCatalogOptimizer::manage';

    /**
     * @var Filter
     */
    private $filter;

    /**
     * @var CollectionFactory
     */
    private $collectionFactory;

    /**
     * @var OptimizerRepositoryInterface
     */
    private $optimizerRepository;

    /**
     * Constructor.
     *
     * @param Context                      $context             Application context.
     * @param Filter                       $filter              Grid mass action selection filter.
     * @param CollectionFactory            $collectionFactory   Optimizer collection factory.
     * @param OptimizerRepositoryInterface $optimizerRepository Optimizer repository.
     */
    public function __construct(
        Context $context,
        Filter $filter,
        CollectionFactory $collectionFactory,
        OptimizerRepositoryInterface $optimizerRepository
    ) {
        parent::__construct($context);

        $this->filter              = $filter;
        $this->collectionFactory   = $collectionFactory;
        $this->optimizerRepository = $optimizerRepository;
    }

    /**
     * Enable or disable the optimizers selected in the grid.
     *
     * @return Redirect
     */
    public function execute()
    {
        /** @var Redirect $resultRedirect */
        $resultRedirect = $this->resultRedirectFactory->create();
        $resultRedirect->setPath('*/*/index');

        $status = (string) $this->getRequest()->getParam('status');
        if (!in_array($status, ['0', '1'], true)) {
            $this->messageManager->addErrorMessage(__('Please select a valid status.'));

            return $resultRedirect;
        }

        try {
            $optimizerIds = $this->filter->getCollection($this->collectionFactory->create())->getAllIds();
        } catch (LocalizedException $exception) {
            $this->messageManager->addErrorMessage($exception->getMessage());

            return $resultRedirect;
        }

        $updatedCount = 0;
        foreach ($optimizerIds as $optimizerId) {
            /*
             * Load and save through the repository, as the optimizer edit form does: the entity manager read
             * handlers populate the category/search term limitations that its save handlers would otherwise
             * wipe, and repository plugins/cache cleaning run as for a regular save.
             */
            try {
                $optimizer = $this->optimizerRepository->getById((int) $optimizerId);
                $optimizer->setIsActive((bool) $status);
                $this->optimizerRepository->save($optimizer);
                $updatedCount++;
            } catch (LocalizedException $exception) {
                $this->messageManager->addErrorMessage($exception->getMessage());
            }
        }

        if ($updatedCount > 0) {
            $this->messageManager->addSuccessMessage(__('A total of %1 record(s) have been updated.', $updatedCount));
        }

        return $resultRedirect;
    }
}

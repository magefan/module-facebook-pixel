<?php
/**
 * Copyright © Magefan (support@magefan.com). All rights reserved.
 * Please visit Magefan.com for license details (https://magefan.com/end-user-license-agreement).
 */

declare(strict_types=1);

namespace Magefan\FacebookPixel\Block\Pixel;

use Magefan\FacebookPixel\Api\ViewProductContentInterface;
use Magefan\FacebookPixel\Block\AbstractPixel;
use Magefan\FacebookPixel\Model\Config;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\Attribute\Source\Status;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Registry;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Framework\View\Element\Context;
use Magento\Store\Model\StoreManagerInterface;

class ViewProductContent extends AbstractPixel
{
    public const VIEW_CONTENT = 'ViewContent';

    /**
     * @var ViewProductContentInterface
     */
    private $viewProductContent;

    /**
     * @var ProductRepositoryInterface
     */
    private $productRepository;

    /**
     * @var Registry
     */
    private $registry;

    /**
     * @var StoreManagerInterface
     */
    private $storeManager;

    /**
     * Preselected products (null if the product does not exist), keyed by product ID and store ID
     *
     * @var array
     */
    private $preselectedProducts = [];

    /**
     * ViewProductContent constructor.
     *
     * @param Context $context
     * @param Config $config
     * @param Json $json
     * @param Registry $registry
     * @param ViewProductContentInterface $viewProductContent
     * @param ProductRepositoryInterface $productRepository
     * @param array $data
     * @param StoreManagerInterface|null $storeManager
     */
    public function __construct(
        Context $context,
        Config $config,
        Json $json,
        Registry $registry,
        ViewProductContentInterface $viewProductContent,
        ProductRepositoryInterface $productRepository,
        array $data = [],
        ?StoreManagerInterface $storeManager = null
    ) {
        $this->registry = $registry;
        $this->viewProductContent = $viewProductContent;
        $this->productRepository = $productRepository;
        $this->storeManager = $storeManager ?: \Magento\Framework\App\ObjectManager::getInstance()
            ->get(StoreManagerInterface::class);
        parent::__construct($context, $config, $json, $data);
    }

    /**
     * Get FB Pixel params
     *
     * @return array
     * @throws NoSuchEntityException
     */
    protected function getParameters(): array
    {
        return $this->viewProductContent->get($this->getCurrentProduct());
    }

    /**
     * Get event name
     *
     * @return string
     */
    protected function getEventName(): string
    {
        return self::VIEW_CONTENT;
    }

    /**
     * Get current product
     *
     * @return Product
     */
    private function getCurrentProduct(): Product
    {
        $product = $this->registry->registry('current_product');
        $productId = (int) $this->_request->getParam('mfpreselect');
        if ($productId && $product instanceof Product && 'configurable' === $product->getTypeId()) {
            $store = $this->storeManager->getStore();
            $storeId = (int) $store->getId();
            $key = $productId . '_' . $storeId;
            if (!array_key_exists($key, $this->preselectedProducts)) {
                $this->preselectedProducts[$key] = null;
                $childIds = $product->getTypeInstance()->getUsedProductIds($product);
                if (in_array($productId, $childIds)) {
                    try {
                        $child = $this->productRepository->getById($productId, false, $storeId);
                        if ((int) $child->getStatus() === Status::STATUS_ENABLED
                            && in_array($store->getWebsiteId(), $child->getWebsiteIds())
                        ) {
                            $this->preselectedProducts[$key] = $child;
                        }
                    } catch (NoSuchEntityException $e) {
                        $this->preselectedProducts[$key] = null;
                    }
                }
            }
            if ($this->preselectedProducts[$key]) {
                $product = $this->preselectedProducts[$key];
            }
        }
        return $product;
    }
}

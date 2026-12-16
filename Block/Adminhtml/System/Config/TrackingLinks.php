<?php

declare(strict_types=1);

namespace AskMerra\Connector\Block\Adminhtml\System\Config;

use Magento\Config\Block\System\Config\Form\Field\FieldArray\AbstractFieldArray;

/** The couriers' tracking pages: one row per courier. */
class TrackingLinks extends AbstractFieldArray
{
    protected function _prepareToRender()
    {
        $this->addColumn('courier', ['label' => __('Courier'), 'style' => 'width:8em']);
        $this->addColumn('url', ['label' => __('Link with {number}'), 'class' => 'required-entry', 'style' => 'width:15em']);
        $this->_addAfter = false;
        $this->_addButtonLabel = __('Add courier');
    }
}

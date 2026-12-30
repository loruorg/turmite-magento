/**
 * Copyright (c) Turmite contributors. MIT license, see LICENSE.
 */
define([
    'uiComponent',
    'Magento_Checkout/js/model/payment/renderer-list'
], function (Component, rendererList) {
    'use strict';

    rendererList.push({
        type: 'turmite',
        component: 'Turmite_CryptoPayment/js/view/payment/method-renderer/turmite'
    });

    return Component.extend({});
});

/**
 * Copyright (c) Turmite contributors. MIT license, see LICENSE.
 */
define([
    'Magento_Checkout/js/view/payment/default',
    'Magento_Checkout/js/model/full-screen-loader'
], function (Component, fullScreenLoader) {
    'use strict';

    return Component.extend({
        defaults: {
            template: 'Turmite_CryptoPayment/payment/turmite',
            redirectAfterPlaceOrder: false
        },

        /**
         * @return {String}
         */
        getDescription: function () {
            return window.checkoutConfig.payment.turmite.description;
        },

        /**
         * Opens the Turmite invoice of the new order.
         */
        afterPlaceOrder: function () {
            fullScreenLoader.startLoader();
            window.location.replace(window.checkoutConfig.payment.turmite.startUrl);
        }
    });
});

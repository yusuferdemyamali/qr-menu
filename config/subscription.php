<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Subscription Activation Mode
    |--------------------------------------------------------------------------
    |
    | Backend gate for the first-activation endpoint (Faz 10.1):
    | - "disabled"  (default): the endpoint answers 404; nothing can be
    |   activated, simulated or otherwise. Hiding the button is NOT enough —
    |   the controller itself refuses to run.
    | - "simulated": test/simulated activation without any real payment.
    |   No receipts, invoices, transaction numbers, card forms or
    |   payment-success screens exist; the UI must label this a simulation.
    |
    */

    'activation_mode' => env('SUBSCRIPTION_ACTIVATION_MODE', 'disabled'),

];

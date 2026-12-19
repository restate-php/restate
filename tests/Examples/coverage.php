<?php

declare(strict_types=1);

// Paths relative to the repository. The leading number counts PHP fences exercised by the tests.
$examples = 'tests/Examples/ExamplesTest.php::';
$recipes = 'tests/Examples/RecipesTest.php::';
$environment = 'tests/Examples/EnvironmentTest.php::';
$compose = 'tests/Quickstart/QuickstartTest.php::';
$runtime = 'tests/Integration/DocumentedRuntimeTest.php::testServerConfiguration';
$routing = 'tests/Standalone/InstallationTest.php::testDiscoveryAndRouting';
$client = 'tests/Standalone/InstallationTest.php::testStandaloneClient';
$symfony = ['examples/symfony/tests/CheckoutTest.php::testCheckout', 'tests/Symfony/walkthrough.sh'];
$quickstart = [$examples . 'testIngressAndRecovery', $client];

return [
    'docs/tutorials/first-service.md' => [1, $examples . 'testHandlerEditsFromTheLessons', $compose . 'testGreetsSarah'],
    'docs/tutorials/durable-execution.md' => [1, $examples . 'testHandlerEditsFromTheLessons', $compose . 'testFinishesAGreetingThePhpServiceWasKilledIn'],
    'docs/tutorials/stateful-counter.md' => [1, $examples . 'testHandlerEditsFromTheLessons', $compose . 'testCountsPerKey'],
    'docs/tutorials/signup-workflow.md' => [$compose . 'testWaitsForTheSignupClick', $examples . 'testSignupExercise'],
    'docs/tutorials/checkout.md' => [1, $examples . 'testCheckout'],
    'docs/tutorials/testing-services.md' => [1, $examples . 'testTwoCustomersExercise'],
    'docs/tutorials/symfony-checkout.md' => $symfony,

    'docs/how-to/communication/calls.md' => [2, $recipes . 'testCallsAndCancellation'],
    'docs/how-to/communication/concurrency.md' => [2, $recipes . 'testParallelCallsAndTimer', $examples . 'testQuotes'],
    'docs/how-to/communication/ingress.md' => [1, $client],
    'docs/how-to/deployment/frankenphp.md' => [1, $runtime],
    'docs/how-to/deployment/identity.md' => [1, $recipes . 'testRequestIdentity'],
    'docs/how-to/deployment/php-fpm.md' => [$runtime],
    'docs/how-to/deployment/psr-15.md' => [3, $routing],
    'docs/how-to/deployment/upgrade.md' => [$environment . 'testUpgradeWhileSuspended'],
    'docs/how-to/installation/local-php.md' => [1, $routing],
    'docs/how-to/serialization/payloads.md' => [1, $recipes . 'testFactoryAndSchema', $recipes . 'testCustomSerializer', $examples . 'testAdapters'],
    'docs/how-to/services/define.md' => [2, $recipes . 'testBuilder', $recipes . 'testFactoryAndSchema'],
    'docs/how-to/services/recurring-work.md' => [1, $recipes . 'testRecurringWork'],
    'docs/how-to/services/side-effects.md' => [1, $recipes . 'testCallsAndCancellation', $examples . 'testCheckout'],
    'docs/how-to/testing/external.md' => [1, $environment . 'testExternalEnvironment'],
    'docs/how-to/testing/multiple-endpoints.md' => [1, $environment . 'testMultipleEndpoints'],
    'docs/how-to/testing/native.md' => [1, $environment . 'testNativeRecovery'],
    'docs/how-to/testing/phpunit.md' => [1, $environment . 'testNativeRecovery'],
    'docs/how-to/workflows/approval.md' => [2, $recipes . 'testWebhook', $examples . 'testApproval'],

    'examples/attribute-greeter.php' => [$examples . 'testHello'],
    'examples/greeter.php' => [$examples . 'testHello'],
    'examples/psr-endpoint-handler.php' => [$examples . 'testHello'],
    'examples/symfony-json-payloads.php' => [$examples . 'testAdapters'],
    'examples/valinor-json-payloads.php' => [$examples . 'testAdapters'],
    'examples/checkout/README.md' => [$examples . 'testCheckout'],
    'examples/checkout/index.php' => [$examples . 'testCheckout'],
    'examples/checkout/services.php' => [$examples . 'testCheckout'],
    'examples/concurrency/README.md' => [$examples . 'testQuotes'],
    'examples/concurrency/index.php' => [$examples . 'testQuotes'],
    'examples/external-events/README.md' => [$examples . 'testApproval'],
    'examples/external-events/index.php' => [$examples . 'testApproval'],
    'examples/ingress-client/README.md' => [$client],
    'examples/ingress-client/composer.json' => [$client],
    'examples/ingress-client/client.php' => [$client],
    'examples/ingress-client/demo.php' => [$client, $examples . 'testIngressAndRecovery'],
    'examples/quickstart/README.md' => [$compose . 'testRegistersTheThreeServices'],
    'examples/quickstart/composer.json' => [$client],
    'examples/quickstart/crash.sh' => [$compose . 'testFinishesAGreetingThePhpServiceWasKilledIn'],
    'examples/quickstart/index.php' => [$client],
    'examples/quickstart/serve.php' => $quickstart,
    'examples/quickstart/src/Counter.php' => $quickstart,
    'examples/quickstart/src/Greeter.php' => $quickstart,
    'examples/quickstart/src/Greeting.php' => $quickstart,
    'examples/quickstart/src/GreetingResponse.php' => $quickstart,
    'examples/quickstart/src/Notifications.php' => $quickstart,
    'examples/quickstart/src/Signup.php' => $quickstart,
    'examples/quickstart/src/StderrLogger.php' => $quickstart,
    'examples/serialization/README.md' => [$examples . 'testAdapters'],
    'examples/serving/README.md' => [$examples . 'testHello', $runtime, $routing],
    'examples/symfony/README.md' => $symfony,
    'examples/symfony/composer.json' => $symfony,
    'examples/symfony/bin/console' => ['tests/Symfony/walkthrough.sh'],
    'examples/symfony/bin/restate.php' => $symfony,
    'examples/symfony/config/bundles.php' => $symfony,
    'examples/symfony/public/index.php' => ['tests/Symfony/walkthrough.sh'],
    'examples/symfony/src/Controller/CheckoutController.php' => $symfony,
    'examples/symfony/src/Gateway.php' => $symfony,
    'examples/symfony/src/Kernel.php' => $symfony,
    'examples/symfony/src/Restate/Checkout.php' => $symfony,
    'examples/symfony/src/Restate/Inventory.php' => $symfony,
    'examples/symfony/src/Restate/Notifications.php' => $symfony,
    'examples/symfony/src/Restate/Payments.php' => $symfony,
    'examples/symfony/tests/CheckoutTest.php' => ['tests/Symfony/install.sh'],
    'examples/testing/README.md' => [$examples . 'testTwoCustomersExercise'],
    'examples/testing/GreeterTest.php' => [$examples . 'testTwoCustomersExercise'],
    'examples/testing/endpoint.php' => [$examples . 'testTwoCustomersExercise'],
];

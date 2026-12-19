# Which service type owns the work?

The deciding question is what an identifier means to the application.

| What the application needs | Service type | Example |
| --- | --- | --- |
| Independent requests, even for the same recipient | Basic Service | [Greeter](../../examples/quickstart/src/Greeter.php) |
| Many operations on the same durable entity | Virtual Object | [Counter](../../examples/quickstart/src/Counter.php) |
| One process per business ID with a result callers can revisit | Workflow | [Signup](../../examples/quickstart/src/Signup.php) |

Two greetings to Mary can proceed independently. Two increments for Mary must see a consistent
previous count, so Restate serialises exclusive handlers for that key. Sam's counter has another key
and can proceed independently. A signup key identifies a particular run. While it is retained,
another `run/send` returns its ID, a second synchronous `run` conflicts, and `attach` waits for
the original result. A shared handler can deliver its verification event.

These are complementary decisions. In [checkout](../../examples/checkout/services.php) one workflow
coordinates an order, one object tracks reservations per product and a stateless service calls
the gateway. The order and product lifetimes are independent.

[Handler contexts](../reference/contexts.md) · [Concurrency](concurrency.md)

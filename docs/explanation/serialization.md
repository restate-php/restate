# Why PHP types and the wire format can differ

The [Symfony adapter](../../examples/symfony-json-payloads.php) receives `user_name` from the client,
but the handler reads `$input->name`. A PHP property name alone would give a misleading API description.

There are three separate decisions:

1. **Bytes:** a serializer decodes the HTTP body. The default JSON serializer produces PHP scalars and arrays.
2. **Mapping:** a mapper constructs the declared DTO. Naming rules, groups and converters can change the shape.
3. **Discovery:** a schema describes what clients should send or receive. Restate sees this description when
   registering the endpoint. Providing a schema doesn't implement a mapper or validate the request for you.

Built-in mapping and inference share enough information to describe simple DTOs. When a converter can
rename properties, an unknown schema is more accurate than guessing. Supplying an explicit schema
is a promise that the configured mapper matches it. A custom bytes-level serializer bypasses JSON mapping.
An endpoint's journal value codec operates on already serialized bytes, so it cannot change DTO fields.

[Map a DTO](../how-to/serialization/payloads.md) · [Precedence](../reference/serialization.md) · [Schema inference](../develop/serialization.md#json-schema-for-discovery)

# Map JSON payloads and publish their schema

## Use a DTO

1. Define a public constructor with typed properties, as in [Greeting](../../../examples/quickstart/src/Greeting.php).
2. Type the handler's second parameter and return value with your input and output classes.
3. [Register the endpoint](../../serving.md#registering-the-deployment) and compare the schema in the
   service playground with a real response. `Greeter/greet` accepts `{"name":"Mary"}`, not `"Mary"`.

## Override discovery

When reflection cannot describe your wire format, add explicit input and output metadata to the
handler. For an object with a required `user_name` string:

```php
#[\Restate\Attributes\Input(schema: [
    'type' => 'object',
    'properties' => ['user_name' => ['type' => 'string']],
    'required' => ['user_name'],
], required: true)]
```

Attach the attribute to the method alongside `#[Handler]`. The inner `required` lists object fields;
the outer one requires a body. This describes the wire format; you still need a matching mapper.

## Use Symfony Serializer or Valinor

Install the [Symfony components](../../develop/serialization.md#symfony-serializer) or
[Valinor](../../develop/serialization.md#valinor). Configure the same mapping you use in your application:

- [Symfony example](../../../examples/symfony-json-payloads.php): register the metadata factory,
  name converter and normalizers. Select `user:write` for input and `user:read` for output.
- [Valinor example](../../../examples/valinor-json-payloads.php): strip `user_` during mapping and
  restore it with a normalizer transformer.

Pass the adapter to `JsonPayloadOptions::new()->withPayloadAdapter($adapter)` and set the result
on `Endpoint::builder()->jsonPayloads(...)` before binding the services. Serve that built endpoint.
[Run both checks](../../../examples/serialization/README.md) with `user_name`, and verify that the
response contains `user_id` instead of `id`.

## Supply a custom serializer

For a different byte format, implement `Restate\Serde` with `serialize`, `deserialize` and `contentType`.
Use the [complete ProfileSerde example](../../develop/serialization.md#custom-serializers).
Select it on the input or output with `serde: ProfileSerde::class`, and configure the corresponding
client direction with `inputSerde()` or `outputSerde()`. Test a round trip and an invalid body.
An explicit serde bypasses JSON mapping. [Precedence](../../reference/serialization.md).

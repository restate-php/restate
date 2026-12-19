# Serialization precedence

When several mechanisms could apply, the SDK picks the first that matches, in this order.

| Decision | Order |
| --- | --- |
| Handler payload format | 1. Explicit payload (`Payload::*`, `#[Input]`, `#[Output]`). 2. Service default serializer. 3. Endpoint default serializer. 4. JSON. A handler without input or with a `void` return stays empty. |
| Context operation format | 1. Serializer passed to the operation. 2. Service default serializer. 3. Endpoint default serializer. 4. JSON. |
| JSON value mapping | Skipped when a custom serializer is in use. Otherwise: 1. The endpoint's `JsonValueMapper`, if it supports the type. 2. The built-in mapping. 3. The decoded value as is, for `array`, `mixed` and untyped payloads. |
| Discovery schema | 1. Explicit schema on `Payload::json()` or the attribute. 2. The configured schema providers, in order (by default `BuiltinJsonSchemaProvider`; none for `JsonPayloadOptions::new()`). 3. Unknown (`true`). |
| Journal value codec | Always last when writing and first when reading, around whatever serializer produced the bytes. |

# JSON adapter endpoints

[Mapping guide](../../docs/how-to/serialization/payloads.md) · [Precedence](../../docs/reference/serialization.md)

Use [native setup](../README.md#run-a-native-example) with one endpoint at a time:

| Endpoint | Start | Request after registration |
| --- | --- | --- |
| [Symfony](../symfony-json-payloads.php) | `just example symfony-json-payloads.php` | `curl localhost:8080/SymfonyAttributeUsers/create --json '{"user_name":"Mary"}'` |
| [Valinor](../valinor-json-payloads.php) | `just example valinor-json-payloads.php` | `curl localhost:8080/ValinorAttributeUsers/create --json '{"user_name":"Mary"}'` |

Both return `user_id` = `user-1` and `user_name` = `Mary`. Symfony also returns `created_at` in ISO 8601.
Replace `Attribute` with `Builder` in the URL to exercise the other service definition.
Stop both servers between examples. `just test examples` checks all four combinations.

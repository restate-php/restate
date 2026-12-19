# Compare shipping quotes

[Run calls in parallel](../../docs/how-to/communication/concurrency.md) · [Futures](../../docs/develop/concurrency.md)

Use [native setup](../README.md#run-a-native-example) with `just example concurrency/index.php`.
After registration, run `curl -X POST localhost:8080/Shipping/compare`. Expect
`{"express":1200,"standard":500}` in cents. [index.php](index.php) starts both calls before awaiting either.
Inspect the child calls in the UI. Stop both servers after the exercise. Test with `just test examples`.

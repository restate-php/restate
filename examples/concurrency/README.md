# Compare shipping quotes

[Run calls in parallel](../../docs/how-to/communication/concurrency.md) · [Futures](../../docs/develop/concurrency.md)

Use [native setup](../README.md#run-a-native-example) with `just example concurrency/index.php`.
After registration, run `curl -X POST localhost:8080/Shipping/compare`. Expect
`{"express":1200,"standard":500}` in cents. [index.php](index.php) starts both calls before awaiting either.
Inspect the child calls in the UI. To race a quote against a two-second timer:

```bash
curl -i localhost:8080/Shipping/deadline --json 1
curl -i localhost:8080/Shipping/deadline --json 0
curl -i localhost:8080/Shipping/deadline --json 7
```

Expect `1200`, HTTP 422 (no same-day service), then HTTP 504 (slow carrier). The timeout
ends the wait; the seven-day quote still completes. Stop both servers after the exercise.
Test with `just test examples`.

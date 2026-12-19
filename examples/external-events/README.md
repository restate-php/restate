# Review a document

[Approval guide](../../docs/how-to/workflows/approval.md) · [Promise reference](../../docs/develop/external-events.md#workflow-durable-promises)

Use [native setup](../README.md#run-a-native-example) with `just example external-events/index.php`.
After registration:

```bash
curl localhost:8080/Review/draft-1/run/send --json '"proposal"'
curl localhost:8080/Review/draft-1/decide --json true
curl localhost:8080/restate/workflow/Review/draft-1/attach
```

Expect an invocation ID, an empty body, then `"Approved: proposal"`. [index.php](index.php) uses
a shared handler to resolve the waiting promise. Use a fresh key to reject another document.
Stop both servers when done. Test with `just test examples`.

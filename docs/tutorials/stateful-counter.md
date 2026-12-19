# 3. Keep state per customer

With the [quickstart](../../examples/quickstart/README.md) running, open a terminal in
`examples/quickstart`. Start with fresh counters. You'll make a change to one customer's state and check another.

```bash
curl localhost:8080/Counter/mary/add --json 1
curl localhost:8080/Counter/mary/add --json 2
curl -X POST localhost:8080/Counter/mary/get
curl -X POST localhost:8080/Counter/sam/get
```

Expect `1`, `3`, `3`, then `0`. Only the key in the URL changed. In
[Counter.php](../../examples/quickstart/src/Counter.php), find the line that writes `count`.
The `add` handler runs exclusively for its key. The shared `get` handler can read that state.

## Add a reset button

Before the final brace of `Counter`, add:

```php
#[Restate\Handler]
public function reset(ObjectContext $ctx): void
{
    $ctx->clear('count');
}
```

```bash
docker compose up --build -d
docker compose ps --all
```

Once `register` exits with code 0, check that rebuilding PHP preserved Mary's count:

```bash
curl -X POST localhost:8080/Counter/mary/get
curl localhost:8080/Counter/sam/add --json 4
curl -X POST localhost:8080/Counter/mary/reset
curl -X POST localhost:8080/Counter/mary/get
curl -X POST localhost:8080/Counter/sam/get
```

Expect `3`, `4`, an empty response, `0`, then `4`. Mary's reset left Sam's count alone.
Inspect the two keys in the [UI](http://localhost:9070). [State reference](../develop/state.md).

Continue to [lesson 4](signup-workflow.md), or remove `reset` and `preview` and run `docker compose down -v`.

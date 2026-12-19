# Tutorials

Start with a working PHP endpoint. Change it, deliberately break it and see which work Restate remembers.
Each lesson ends with something you can check. The first four share one [Docker project](../../examples/quickstart/README.md).

| Lesson | What you will do | Tools |
| --- | --- | --- |
| 1. [Your first service](first-service.md) | Add and call a handler | Docker Compose, curl, Git |
| 2. [Survive a crash](durable-execution.md) | Inspect a retry, kill PHP and recover the same invocation | Same project, POSIX shell |
| 3. [A stateful counter](stateful-counter.md) | Change two counters independently | Same project |
| 4. [Email verification](signup-workflow.md) | Resume a waiting workflow from another request | Same project |
| 5. [Order checkout](checkout.md) | Reserve stock, charge and compensate a decline | PHP, Composer, extension, `restate-server` |
| 6. [Integration testing](testing-services.md) | Add a PHPUnit test against a real server | Same native tools |
| 7. [Symfony checkout](symfony-checkout.md) | Stop one worker while the other keeps serving | SDK checkout, dev shell and Docker with Buildx |

You can take lessons 5–7 independently. To start over in lessons 1–4, run `docker compose down -v`
in `examples/quickstart` to discard the exercise state. Undo your lesson edits before rebuilding.

[Solve a task](../how-to/README.md) · [Look up an API](../reference/README.md) · [Understand replay](../explanation/README.md)

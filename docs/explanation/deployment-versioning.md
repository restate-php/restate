# Why deployments are immutable

A **deployment** is one endpoint URL registered with Restate ([Registering the deployment](../serving.md#registering-the-deployment)). Restate treats deployments as **immutable**: every retry and resumption of an invocation goes to the deployment the invocation started on, because replaying a journal needs the code that wrote it ([Versioning](https://docs.restate.dev/services/versioning)). New invocations go to the latest deployment that has the service.

See [Deploy a new version](../how-to/deployment/upgrade.md) for the rollout procedure.

Replacing the code behind a URL that is already registered (a `git pull` on the server, a new image with the same address) makes in-flight invocations replay against code that did not write their journal. Changing what happens inside a `$ctx->run()` callback is safe. Adding, removing or reordering context actions, or changing their arguments, leads to journal mismatches ([Fixing a bug by updating deployed code](https://docs.restate.dev/services/versioning#fixing-a-bug-by-updating-deployed-code)). To move a stuck invocation to a fixed deployment, pause it and resume it there (`restate invocations resume <invocation_id> --deployment <deployment_id>`).

A few more rules from Restate:

- **Registering a URL that is already registered changes nothing.** Restate cannot tell that the code behind it changed, so it keeps the services and handlers it discovered first (checked with Restate 1.8.1).
- **`force: true`** (`--force` with the CLI) replaces the deployment at that URL in place: Restate discovers the services again, and in-flight invocations continue on the new code. Use it in **development only**, after you add or rename handlers.
- **Breaking changes are refused.** A new deployment that removes or renames a handler, or changes a service's type, fails to register unless you pass `--breaking` (implied by `--force`). Update callers first.
- **State outlives deployments.** Virtual Object state carries over to the new version, so keep its format backward compatible.
- **Long waits pin old code.** An invocation that sleeps for a month keeps its deployment alive for a month. Prefer short handlers that schedule follow-up work with delayed messages ([Scheduling with delayed messages](../develop/timers.md#scheduling-with-delayed-messages)).

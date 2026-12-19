# Deploy a new handler version safely

To release a new version of your services:

1. Deploy the new code at a **new URL**, next to the old one (another host name, port or container).
2. Register the new URL. New invocations go to it; invocations in flight stay on the old deployment.
3. **Keep the old deployment running until it drains.** `restate deployments describe <deployment_id> --extra` lists its in-flight invocations.
4. Remove the old deployment (`restate deployments remove <deployment_id>`), then shut it down.

Verify that new calls reach the new deployment and existing workflow IDs still attach successfully. If an old deployment is pinned, inspect its journal before moving it. [Why deployments are immutable](../../explanation/deployment-versioning.md) · [Symfony worker rollout](../../symfony.md#production).

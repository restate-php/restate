# Which external event fits?

In [Signup](../../examples/quickstart/src/Signup.php), an email link refers to a particular workflow. A durable promise lets the click arrive before or after the workflow starts waiting. A webhook provider that only knows an opaque callback ID has different needs.

| | Awakeable | Signal | Durable promise |
| --- | --- | --- | --- |
| Addressed by | A generated id | An invocation id and a name | A workflow key and a name |
| Completed by | Any handler, the ingress client, or any system over HTTP | Another handler | Any handler of the same workflow run |
| Completes | Once | Any number of times; each wait takes the next delivery | Once; every handler of the run can read the result |
| Waited for in | Any service type | Any service type | Workflow handlers |

- Use an **awakeable** when an external system needs a one-shot callback token that it completes through Restate's HTTP API.
- Use a **signal** when another handler needs to send one or more messages to an invocation that is already running, without setting up an id first.
- Use a **durable promise** when the value belongs to a workflow run and its handlers should be able to read it, during and after the run.

For long waits, combine any of them with a durable timer to time out ([Timeouts](../develop/timers.md#timeouts)).

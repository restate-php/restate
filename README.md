<picture>
  <source media="(prefers-color-scheme: dark)" srcset=".github/assets/logo2-dark.png">
  <img src=".github/assets/logo2.png" alt="Restate PHP SDK logo" width="100%">
</picture>

# Restate PHP SDK

[![GitHub Workflow Status](https://img.shields.io/github/actions/workflow/status/restate-php/restate/ci.yaml?style=flat-square)](https://github.com/restate-php/restate/actions/workflows/ci.yaml)
[![Quickstart](https://img.shields.io/github/actions/workflow/status/restate-php/restate/quickstart.yaml?style=flat-square&label=quickstart)](https://github.com/restate-php/restate/actions/workflows/quickstart.yaml)
[![OpenSSF Scorecard](https://api.securityscorecards.dev/projects/github.com/restate-php/restate/badge?style=flat-square)](https://securityscorecards.dev/viewer/?uri=github.com/restate-php/restate)
[![PHP](https://img.shields.io/badge/php-8.4%20%7C%208.5%20%7C%208.6-777bb4?style=flat-square)](docs/compatibility.md)

[Restate](https://restate.dev) is a system for building resilient applications with durable execution. This
repository is an SDK for writing Restate services in **PHP**: handlers whose steps, calls, timers and state Restate
records, so they run to completion across crashes, restarts and deploys.

> [!WARNING]
> This is a **community-maintained, unofficial** SDK: it is not an official Restate SDK and is not supported by
> Restate.

## A durable handler

```php
use Restate\Attributes as Restate;
use Restate\Context;

#[Restate\Service('Onboarding')]
final class Onboarding
{
    public function __construct(private readonly Mailer $mailer) // your own mail client
    {
    }

    #[Restate\Handler]
    public function start(Context $ctx, string $email): string
    {
        // A durable step: once it succeeds, a retry of the handler skips it.
        $ctx->run('welcome email', fn () => $this->mailer->send($email, 'Welcome!'));

        // A durable timer: no PHP process waits, and it survives restarts.
        $ctx->sleep(3 * 24 * 3600 * 1000);

        $ctx->run('follow-up email', fn () => $this->mailer->send($email, 'How is it going?'));

        return "Onboarded {$email}";
    }
}
```

## Quickstart

The [Docker quickstart](examples/quickstart/README.md) runs a PHP service and a Restate server with Docker Compose.
You don't need PHP on your machine.

```bash
git clone https://github.com/restate-php/restate.git
cd restate/examples/quickstart
```

```bash
docker compose up --build -d
docker compose ps --all
```

Once `register` exits with code 0:

```bash
curl localhost:8080/Greeter/greet --json '{"name": "Sarah"}'   # {"message":"You said hi to Sarah!"}, about 5 seconds later
```

Then open the Restate UI at <http://localhost:9070>. The
[first tutorial](docs/tutorials/first-service.md) explains each step, and continues with retries, a kill of PHP
mid-request that Restate finishes anyway, state in a Virtual Object, and a Workflow waiting for an event.
Run `docker compose down -v` to discard the exercise state.

## Installation

| Package | Install | For |
| --- | --- | --- |
| `restate/ext-restate` | `pie install restate/ext-restate` | The PHP extension, needed wherever services are served |
| `restate/sdk` | `composer require restate/sdk` | Writing and serving services |
| `restate/ingress` | `composer require restate/ingress` | Calling services from your application, without the extension |
| `restate/symfony-bundle` | [Preview on main](docs/symfony.md) | [Symfony](docs/symfony.md) ingress and optional named workers |
| `restate/testing` | `composer require --dev restate/testing` | Integration tests against a real Restate server |

[PIE](https://github.com/php/pie) installs a prebuilt extension on [supported platforms](#compatibility).
[Installation](docs/installation.md) covers Docker images, building from source, Nix, and verifying releases.

[Run without Docker](docs/how-to/installation/local-php.md) · [Release and preview features](docs/compatibility.md#versions)

## Documentation

| I want to… | Start here |
| --- | --- |
| Build a service and see it recover | [Tutorials](docs/tutorials/README.md) |
| Integrate, test or deploy a service | [How-to guides](docs/how-to/README.md) |
| Look up a method, attribute or setting | [Reference](docs/reference/README.md) |
| Understand replay, state or suspension | [Explanation](docs/explanation/README.md) |
| Run a complete project | [Examples](examples/README.md) |

[All documentation](docs/README.md) · [SDK status](docs/status.md) · [Restate server documentation](https://docs.restate.dev) · [Contributing](CONTRIBUTING.md)

## Compatibility

| | Supported |
| --- | --- |
| PHP | 8.4, 8.5, 8.6; NTS and ZTS |
| Restate server | 1.8 or newer ([Compatibility](docs/compatibility.md#restate-server-versions)) |
| Prebuilt extension | Linux x86_64 and arm64, glibc 2.28+ and musl. Elsewhere, including macOS: build from source |

Endpoints use Restate's request/response protocol, not bidirectional streaming. [Compatibility](docs/compatibility.md)
has the details.

## License

The project is licensed under the [MIT License](LICENSE).

# Restate for Symfony

Autowire `Restate\Ingress\IngressClient` in a Symfony 7.4 or 8.x application. Serve attributed Basic Services, Virtual Objects and Workflows on dedicated HTTP listeners using the same kernel and compiled container.

```shell
composer require restate/symfony-bundle
```

Register `Restate\SymfonyBundle\RestateBundle` in `config/bundles.php`. Calling services needs no native extension. To host them too, install the matching [extension and SDK](https://github.com/restate-php/restate/blob/main/docs/installation.md).

See the [Symfony guide](https://github.com/restate-php/restate/blob/main/docs/symfony.md) and [runnable checkout application](https://github.com/restate-php/restate/tree/main/examples/symfony). Development and issues live in [restate-php/restate](https://github.com/restate-php/restate).

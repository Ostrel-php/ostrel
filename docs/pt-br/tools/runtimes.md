---
title: Runtimes e modo worker
description: Execute o Ostrel no php-fpm ou no FrankenPHP, incluindo o modo worker.
source_blob: 0ef766b2090c
---

O Ostrel roda nos runtimes habituais do Symfony, sem nada a configurar:

- php-fpm atrás do nginx, ou de qualquer outro servidor web;
- [FrankenPHP][frankenphp], no modo clássico;
- FrankenPHP no [modo worker][worker], em que a aplicação permanece em memória entre as requisições.

Cada runtime é testado a cada mudança, com PHP 8.4, 8.5 e 8.6.

## Modo worker

No modo worker, o kernel é inicializado uma vez e trata muitas requisições: sem custo de inicialização por requisição, mas um valor mantido em memória por uma requisição pode ser visto pela seguinte. O Symfony Runtime detecta o modo worker sozinho. Com a imagem oficial do FrankenPHP, inicie o worker com:

```bash
FRANKENPHP_CONFIG="worker ./public/index.php"
```

O Symfony reinicializa os serviços com a tag `kernel.reset` entre duas requisições.

### O que o Ostrel garante

O Ostrel não guarda nada de uma requisição para a seguinte: formato negociado, código de status, identificador de correlação, links de paginação, ordenação, escopo dos erros e dados do profiler pertencem todos à sua requisição. Isso é garantido por três verificações:

- cenários que enviam requisições sucessivas ao mesmo kernel e verificam que nenhuma herda algo da anterior;
- um teste que inspeciona cada serviço do Ostrel: uma propriedade que pode mudar só é permitida em um serviço reinicializado entre as requisições;
- a aplicação sandbox, servida em modo worker na CI, que recebe requisições alternadas (erro e sucesso, XML e JSON, listas filtradas e não filtradas).

O documento OpenAPI é construído uma única vez, no aquecimento do cache, e compartilhado por todas as requisições.

### O seu próprio código

As mesmas regras se aplicam aos seus serviços:

- mantenha os serviços sem estado: nenhuma propriedade escrita durante uma requisição;
- um serviço que precisa guardar um valor durante uma requisição implementa `Symfony\Contracts\Service\ResetInterface` e o esvazia em `reset()`;
- uma propriedade estática pode armazenar em cache o que deriva do código, como reflection, nunca dados de uma requisição.

Controllers e handlers também são serviços: escreva o resultado de uma requisição em uma variável local, nunca em uma propriedade.

O design é descrito no [ADR 0004](../../adr/0004-dual-runtime.md).

[frankenphp]: https://frankenphp.dev/
[worker]: https://frankenphp.dev/docs/worker/

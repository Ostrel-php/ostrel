---
title: Web Profiler
description: Veja qual regra produziu o formato, o status e o problema de uma resposta.
source_blob: 96136af2e91d
---

O Ostrel toma várias decisões entre a rota e a resposta: o formato, o código de status, a página, a ordenação, o problema. Quando uma resposta não é a esperada, o painel do Ostrel no [profiler do Symfony][profiler] mostra qual regra a produziu e o que o controller retornou.

O painel aparece assim que o profiler é instalado, nos ambientes em que ele está ativado:

```bash
composer require --dev symfony/profiler-pack
```

Não há nenhuma opção do Ostrel: o painel segue `framework.profiler`.

## Abrindo o painel

Uma API não tem página HTML para exibir a barra de ferramentas. Cada resposta registrada pelo profiler carrega um cabeçalho `X-Debug-Token-Link` com o endereço do seu perfil:

```bash
curl -si 'https://localhost/books?sort=-year' | grep -i x-debug-token-link
```

Abra-o e, em seguida, selecione o painel **Ostrel**. As últimas requisições também são listadas em `/_profiler`.

## O que ele mostra

| Seção | Conteúdo |
|---|---|
| Rota | O nome, o atributo e o controller, ou o DTO e o seu handler. Para `#[GetList]`: paginação (por número de página ou por cursor), tamanho de página, campos ordenáveis e ordenação padrão. A [versão da API](../guides/versioning.md) e a sua obsolescência |
| Negociação de conteúdo | O cabeçalho `Accept` recebido, os media types ativados, o formato selecionado e se a rota o fixou |
| Status | O código de status e a sua origem: o `status` da rota, um `#[Serialize]` explícito, o `204` de um resultado `null`, o `200` padrão, uma `Response` retornada pelo controller ou um erro |
| Coleção | A página, o tamanho de página e o total, ou o cursor recebido e se existe uma página seguinte ou anterior; a ordenação aplicada e o DTO de filtro com os seus valores |
| Resultado do controller | O valor retornado pelo controller, antes do mapeamento, do envelope e da serialização, com a classe de destino de `map` |
| Problema | O tipo, o título, o status e o `instance` do problema, a classe da exceção e a origem do seu status: `framework.exceptions`, `#[Problem]`, a própria exceção ou o `500` padrão |

O `instance` exibido para um problema é o identificador de correlação que o cliente recebeu: use-o para encontrar o perfil de um erro relatado por um cliente durante o desenvolvimento.

## Limites

- Com `map`, o resultado exibido é o objeto de origem, muitas vezes uma entidade, e não o DTO de saída.
- Um controller que retorna uma `Response` não tem resultado a exibir: o painel informa isso.
- O resultado pode conter dados sensíveis, como o hash da senha de uma entidade, gravados no armazenamento do profiler. Assim como o resto do profiler, nunca o ative em produção.

O design é descrito no [ADR 0016](../../adr/0016-web-profiler-panel.md).

[profiler]: https://symfony.com/doc/current/profiler.html

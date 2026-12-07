# Fábrica de Sites — capturas da fase 5

As capturas mostram dados fictícios. Cada modelo foi renderizado em quatro estados (`full`, `minimal`, `landline`, `long-services`) e quatro larguras (375, 1440, 1920 e 3440 px). Antes de cada captura, a página foi percorrida para carregar imagens com `loading="lazy"`.

Padrão de arquivo: `{modelo}-{estado}-{largura}.jpg`. As capturas antigas da fase 4 em PNG permanecem para comparação.

| Modelo | Completo 1440 px | Completo 375 px | Sem vídeo¹ | Com vídeo¹ |
| --- | --- | --- | ---: | ---: |
| Barbearia | [Abrir](barbearia-full-1440.jpg) | [Abrir](barbearia-full-375.jpg) | 494 KiB | 853 KiB |
| Saúde | [Abrir](saude-full-1440.jpg) | [Abrir](saude-full-375.jpg) | 238 KiB | 377 KiB |
| Restaurante | [Abrir](restaurante-full-1440.jpg) | [Abrir](restaurante-full-375.jpg) | 286 KiB | 977 KiB |
| Negócio local | [Abrir](negocio-local-full-1440.jpg) | [Abrir](negocio-local-full-375.jpg) | 253 KiB | 575 KiB |
| Salão de beleza | [Abrir](salao-beleza-full-1440.jpg) | [Abrir](salao-beleza-full-375.jpg) | 402 KiB | 824 KiB |
| Pet shop | [Abrir](pet-shop-full-1440.jpg) | [Abrir](pet-shop-full-375.jpg) | 210 KiB | 903 KiB |
| Academia | [Abrir](academia-full-1440.jpg) | [Abrir](academia-full-375.jpg) | 222 KiB | 461 KiB |
| Oficina | [Abrir](oficina-full-1440.jpg) | [Abrir](oficina-full-375.jpg) | 268 KiB | 738 KiB |
| Advocacia | [Abrir](advocacia-full-1440.jpg) | [Abrir](advocacia-full-375.jpg) | 358 KiB | 1069 KiB |
| Escola | [Abrir](escola-full-1440.jpg) | [Abrir](escola-full-375.jpg) | 288 KiB | 558 KiB |
| Imobiliária | [Abrir](imobiliaria-full-1440.jpg) | [Abrir](imobiliaria-full-375.jpg) | 260 KiB | 720 KiB |
| Fallback | [Abrir](default-full-1440.jpg) | [Abrir](default-full-375.jpg) | 253 KiB | 575 KiB |

¹ HTML renderizado mais arquivos locais únicos de imagem e fonte referenciados pela página; ambas as colunas incluem o poster, e a coluna desktop inclui o MP4. Não inclui cabeçalhos de rede nem recursos do mapa do Google. No celular e com movimento reduzido, o MP4 não é requisitado.

Verificação automática: sem rolagem horizontal em 375, 768, 1280, 1440, 1920, 2560 e 3440 px no estado completo, e nas quatro larguras de captura para os outros três estados e nomes longos. Nenhum erro de página; somente o mapa do Google é requisitado externamente quando há endereço.

## Conferência visual do salão

O modelo de salão foi comparado em 375 e 1440 px com a [referência enviada pelo dono](https://valyos.com.br/s/realce-cabeleireiros-e-comercio-de-cosme?e=HNNZENN3nV). A comparação levou à seção escura de serviços com três fotos grandes alternadas e lista compacta para os demais serviços. As imagens de atendimento são ilustrativas e identificadas como tal; nenhum texto, foto, marca ou código da referência foi incorporado.

# Revisão dos modelos

| Modelo | Hero | Origem | Esqueleto próprio | Peso sem vídeo | Vídeo | Seções | Mais parecido | Seções iguais |
| --- | --- | --- | --- | ---: | ---: | ---: | --- | ---: |
| salao-beleza | cadeiras de salão | Pexels 7195821 | sim | 556 kB | 0 kB | 8 | pet-shop | 17% |
| barbearia | cadeiras de barbeiro | acervo LeadForge | sim | 389 kB | 0 kB | 7 | pet-shop | 17% |
| pet-shop | cão e gato | Pexels 16395150 | sim | 177 kB | 0 kB | 6 | salao-beleza | 17% |
| academia | aparelhos de academia | Pexels 29149073 | sim | 184 kB | 0 kB | 6 | salao-beleza | 17% |
| oficina | oficina com elevador | Pexels 33814732 | sim | 223 kB | 0 kB | 6 | salao-beleza | 17% |
| advocacia | mesa e documento jurídico | Pexels 6077447 | sim | 214 kB | 0 kB | 6 | salao-beleza | 17% |
| escola | sala de aula | Pexels 36650153 | sim | 226 kB | 0 kB | 6 | salao-beleza | 17% |
| imobiliaria | mosaico residencial | Pexels 29252625 / 6920445 / 5098560 | sim | 222 kB | 0 kB | 6 | salao-beleza | 17% |
| saude | sala de espera clínica | Pexels 8459996 | sim | 174 kB | 0 kB | 6 | salao-beleza | 17% |
| restaurante | pratos de massa | Pexels 6241091 | sim | 248 kB | 0 kB | 6 | salao-beleza | 17% |
| negocio-local | atendimento no balcão | Pexels 7667454 | sim | 200 kB | 0 kB | 6 | salao-beleza | 17% |
| default | atendimento no balcão | Pexels 7667454 | sim | 199 kB | 0 kB | 6 | salao-beleza | 17% |

## Se??es exclusivas

- **salao-beleza:** salao-abertura, salao-servicos, salao-horario, salao-sobre, salao-lookbook, salao-duvidas, salao-contato
- **barbearia:** barbearia-abertura, barbearia-cortes, barbearia-agendar, barbearia-historia, barbearia-detalhes, barbearia-contato
- **pet-shop:** pet-abertura, pet-cuidados, pet-antes, pet-sobre, pet-contato
- **academia:** academia-inicio, academia-modalidades, academia-primeira-visita, academia-sobre, academia-contato
- **oficina:** oficina-inicio, oficina-ordem, oficina-antes, oficina-sobre, oficina-contato
- **advocacia:** advocacia-abertura, advocacia-atuacao, advocacia-primeiro-contato, advocacia-escritorio, advocacia-contato
- **escola:** escola-abertura, escola-atividades, escola-matriculas, escola-conheca, escola-contato
- **imobiliaria:** imobiliaria-abertura, imobiliaria-opcoes, imobiliaria-avaliacao, imobiliaria-sobre, imobiliaria-contato
- **saude:** saude-abertura, saude-atendimentos, saude-primeira-consulta, saude-conheca, saude-contato
- **restaurante:** restaurante-abertura, restaurante-cardapio, restaurante-como-pedir, restaurante-sobre, restaurante-contato
- **negocio-local:** comercio-abertura, comercio-servicos, comercio-como-falar, comercio-sobre, comercio-contato
- **default:** geral-abertura, geral-opcoes, geral-como-falar, geral-sobre, geral-contato

## Correções do salão

1. Os fundos de “Sobre” e “Perguntas frequentes” ocupam toda a largura das respectivas seções.
2. A faixa inicia com o primeiro serviço inteiro, usa máscara de transparência e pausa ao receber foco ou hover.
3. Cada `src` de imagem aparece uma única vez; “Sobre” e a faixa fotográfica usam arquivos diferentes.
4. O iframe usa o endereço `https://www.google.com/maps?q=…&output=embed`, altura mínima de 360 px e indicador visível quando não carrega.
5. Os blocos de serviços alinham numeral, título, descrição e link sem espaço excessivo.
6. O rótulo do hero aparece apenas uma vez.
7. A frase “Um convite para se cuidar.” foi mantida.

As capturas do mapa mostram o indicador de localização porque a requisição externa do Google foi ignorada durante o teste. A página publicada pode carregar o iframe diretamente.

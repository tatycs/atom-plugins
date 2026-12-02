# metaIsadSyncPlugin – instalação

[English](INSTALL.md) · Manual de uso: [MANUAL.pt_BR.md](MANUAL.pt_BR.md)

O metaIsadSyncPlugin aplica os metadados ISAD registrados no Archivematica
(colunas `isad.*` do `metadata.csv`) às descrições do AtoM criadas a partir de
um AIP, e sincroniza de novo depois de uma reingestão de metadados. Ele roda
dentro do AtoM: o sistema operacional e a forma de instalação do AtoM (Docker,
máquina virtual ou servidor) não importam, só a versão do AtoM e os serviços
abaixo.

## 1. Requisitos

### Testado

| Componente | Versão |
|---|---|
| AtoM | 2.10.2 (Docker, container Alpine Linux) |
| PHP | 8.3.36 |
| Banco de dados | Percona Server 8.4 (compatível com MySQL 8) |
| Tema do AtoM | Dominion B5 (`arDominionB5Plugin`) |
| Archivematica | 1.18.0, Storage Service 0.24 |

### Obrigatório

1. **AtoM 2.10.x.** O plugin usa classes e comportamentos verificados no código
   do AtoM 2.10.2.
2. **PHP 8.3.36 ou superior** (ou 8.4.27, 8.5.12), ou um pacote da
   distribuição com as correções aplicadas. Versões anteriores têm duas falhas
   críticas de execução remota de código (CVE-2026-109618, CVE-2026-109619)
   que podem ser exploradas sem login, antes de o AtoM ou qualquer plugin
   rodar; por isso nenhum plugin consegue contorná-las. Veja o
   [aviso do php.net de 21 de outubro de 2026](https://www.php.net/archive/2026.php#2026-10-21-5).
3. **MySQL 8 ou Percona 8**, como exige o AtoM 2.10. MariaDB não é suportado: o
   plugin compara nomes com a collation `utf8mb4_0900_as_ci`, que só existe no
   MySQL 8.
4. **O worker de tarefas do AtoM (Gearman) rodando**, para o botão de
   sincronização e o "Sincronizar descrições afetadas". A linha de comando
   funciona sem ele.
5. **`arStorageServicePlugin` ativo e configurado** com o Storage Service do
   Archivematica (endpoint, usuário, chave de API): é por ele que o plugin lê o
   METS do AIP.
6. **O Archivematica envia DIPs para este AtoM** (envio de DIP configurado no
   dashboard do Archivematica), para que as descrições existam antes de uma
   sincronização.

### Não testado

- AtoM 2.9 ou anterior: provavelmente precisa de ajustes (tema, PHP e modelo
  mais antigos).
- Temas diferentes do Dominion B5: o plugin funciona, mas o botão de
  sincronização pode ficar acima do rodapé em vez da lista "Tarefas" da barra
  lateral.
- Versões do Archivematica diferentes da 1.18: o formato do METS é estável há
  várias versões, mas elas não foram testadas.
- AIPs muito grandes (METS de centenas de megabytes).

### METS grandes

O plugin carrega o METS inteiro do AIP na memória e o lê com
`LIBXML_PARSEHUGE`; por isso os limites usuais do libxml (10 MB por nó de
texto, 256 níveis de aninhamento) não valem: o METS de AIPs grandes passa
deles. Os limites que continuam valendo são o `memory_limit` do PHP (o
documento lido ocupa várias vezes o tamanho do arquivo) e o tempo de execução
da tarefa. O METS só vem do Storage Service configurado no AtoM, com
autenticação; o acesso à rede e as entidades externas continuam desligados
(`LIBXML_NONET`, sem substituição de entidades). Para AIPs muito grandes,
aumente o `memory_limit` do worker de tarefas e da linha de comando, e
prefira a linha de comando ou o cron ao botão de sincronização.

## 2. Instalação

`<atom>` abaixo é a pasta raiz do AtoM: `/atom/src` nas imagens Docker do AtoM,
geralmente `/usr/share/nginx/atom` numa instalação tradicional. Rode os comandos
`php` a partir dessa pasta, com o usuário que roda o AtoM (`www-data` no
Ubuntu), ou dentro do container do AtoM no Docker.

### 2.1 Baixar

Baixe o repositório (ou um arquivo de versão) e use só a pasta do plugin:

```bash
git clone https://github.com/tatycs/atom-plugins.git
```

### 2.2 Copiar o plugin para o AtoM

```bash
cp -r atom-plugins/plugins/metaIsadSyncPlugin <atom>/plugins/
```

No Docker, copie para a pasta do código-fonte do AtoM montada nos containers (a
que aparece como `/atom/src`), para que o container web e o do worker vejam o
plugin.

### 2.3 Ativar o plugin

No AtoM: **Administração > Plugins**, marque **metaIsadSyncPlugin**, **Salvar**.
Ou pela linha de comando:

```bash
php symfony tools:atom-plugins add metaIsadSyncPlugin
```

### 2.4 Limpar o cache

```bash
php symfony cc
```

Limpar o cache afeta quem estiver usando o AtoM; faça quando ninguém estiver.

### 2.5 Criar as tabelas e as entradas de menu do plugin

```bash
php plugins/metaIsadSyncPlugin/bin/meta-isad meta-isad:install
php symfony cc
```

Isso cria cinco tabelas (`meta_isad_sync_*`) e duas entradas de menu:
**Administração > Sincronização ISAD** (definições) e **Gerenciar > Termos
pendentes (ISAD)**. Pode rodar de novo sem problema. O segundo `cc` faz os menus
aparecerem.

Os comandos do plugin usam `bin/meta-isad`, e não `php symfony`: o script
`symfony` do AtoM não enxerga as tasks de plugins ativados em Administração >
Plugins.

### 2.6 Reiniciar o worker de tarefas

O worker aprende a tarefa do plugin (`metaIsadSyncJob`) quando inicia.

- Docker: `docker restart <container do worker do AtoM>` (por exemplo
  `atom-atom_worker-1`).
- Instalação tradicional (systemd): `sudo systemctl restart atom-worker`.

### 2.7 Conferir (opcional)

```bash
php symfony tools:run plugins/metaIsadSyncPlugin/test/storeRoundTrip.php
php plugins/metaIsadSyncPlugin/bin/meta-isad help meta-isad:sync
```

O primeiro comando deve terminar com "All checks passed." Nenhum dos dois altera
dados.

## 3. Configuração

1. **Conexão com o Storage Service:** **Administração > Definições > Storage
   Service**: endpoint (por exemplo `http://storage-service:8000/api/v2`),
   usuário e chave de API de um usuário do Storage Service. Recomenda-se um
   usuário só para o AtoM (por exemplo `atom`).
2. **Definições do plugin:** **Administração > Sincronização ISAD**:
   - **Regras de conflito**: o que fazer quando os valores são diferentes,
     quando o campo está vazio no AtoM e quando um valor foi retirado no
     Archivematica.
   - **Permissões**: os grupos do AtoM que podem alterar estas definições e os
     que podem rodar o plugin. Administradores sempre podem as duas coisas; as
     permissões do próprio AtoM continuam valendo (editar a descrição, criar
     termos).

## 4. Linha de comando e cron

```bash
php plugins/metaIsadSyncPlugin/bin/meta-isad meta-isad:sync --user=<usuario-atom> --aip=<uuid>
php plugins/metaIsadSyncPlugin/bin/meta-isad meta-isad:sync --user=<usuario-atom> --slug=<slug-da-descricao>
php plugins/metaIsadSyncPlugin/bin/meta-isad meta-isad:sync --user=<usuario-atom> --all
```

- `--aip`: todas as descrições daquele AIP; `--slug`: aquela descrição e as que
  estão abaixo dela; `--all`: todos os AIPs importados, pulando os que não
  tiveram o METS alterado.
- `--user` é o usuário do AtoM registrado como autor das mudanças; para o cron,
  crie um usuário só para isso.
- `--dry-run` mostra o relatório sem gravar nada.
- `--on-different=update|keep`, `--on-empty-in-atom=fill|skip` e
  `--on-emptied-in-mets=clear|keep` substituem as regras de conflito numa
  execução.
- O relatório de cada execução também fica em **Gerenciar > Tarefas**.

Exemplo de cron (instalação tradicional, toda noite às 2h):

```cron
0 2 * * * cd /usr/share/nginx/atom && php plugins/metaIsadSyncPlugin/bin/meta-isad meta-isad:sync --user=sync-bot --all
```

No Docker, rode o mesmo comando com
`docker exec -w /atom/src <container do AtoM> php plugins/metaIsadSyncPlugin/bin/meta-isad ...`.

## 5. Atualizar

1. Substitua `<atom>/plugins/metaIsadSyncPlugin` pela versão nova.
2. `php symfony cc`
3. `php plugins/metaIsadSyncPlugin/bin/meta-isad meta-isad:install` (aplica
   tabelas ou menus novos; os dados existentes são mantidos)
4. `php symfony cc`
5. Reinicie o worker de tarefas.

## 6. Desinstalar

1. **Administração > Plugins**: desmarque **metaIsadSyncPlugin**, **Salvar**;
   depois `php symfony cc`.
2. **Administração > Menus**: apague "Sincronização ISAD" e "Termos pendentes de avaliação
   (ISAD)".
3. Remova `<atom>/plugins/metaIsadSyncPlugin`.
4. Opcional, para apagar os dados do plugin (não dá para desfazer): apague as
   tabelas `meta_isad_sync_pending_term_object`, `meta_isad_sync_pending_term`,
   `meta_isad_sync_term_mapping`, `meta_isad_sync_ignored_term` e
   `meta_isad_sync_mets_checksum`, e as definições do AtoM cujo nome começa com
   `meta_isad_sync_`.

As descrições mantêm os valores gravados pelo plugin; termos e registros de
autoridade criados pela página de termos pendentes continuam no AtoM.

## 7. Problemas comuns

| Sintoma | Causa e solução |
|---|---|
| "The task meta-isad:sync does not exist" | Use `php plugins/metaIsadSyncPlugin/bin/meta-isad`, e não `php symfony`. |
| "Plugin tables missing" | Rode o `meta-isad:install` (seção 2.5). |
| "Nenhum processador de tarefas está disponível" depois do botão | Reinicie o worker de tarefas (seção 2.6). |
| As entradas de menu não aparecem | Rode `php symfony cc` depois do `meta-isad:install`. |
| Textos em inglês numa interface em português | Rode `php symfony cc` depois de instalar ou atualizar. |
| Storage Service "HTTP 401" no relatório | Usuário ou chave de API errados em Administração > Definições > Storage Service. |
| O botão fica acima do rodapé, e não em "Tarefas" | O tema não é o Dominion B5; o botão funciona assim mesmo. |
| Linhas de pasta (`objects/pasta/`) listadas em "Rows skipped" | Esperado: o Archivematica registra os metadados da pasta, mas a importação de DIP do AtoM nunca os aplica (com ou sem arranjo), então o plugin também não. |
| Código de idioma "not a valid code" | Use os códigos do AtoM (`pt`, `en`, `pt_BR`), e não ISO 639-2 (`por`). |

Mais detalhes (em inglês): [especificação](../../docs/specs/metaIsadSyncPlugin-v1.md),
[decisões (ADRs)](../../docs/adr/), [registro de mudanças](../../CHANGELOG.md).

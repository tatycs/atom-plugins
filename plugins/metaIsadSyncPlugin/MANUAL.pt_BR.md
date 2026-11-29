# metaIsadSyncPlugin – manual de uso

[English](MANUAL.md) · Instalação: [INSTALL.pt_BR.md](INSTALL.pt_BR.md)

## 1. O que o plugin faz

O AtoM, ao importar um DIP do Archivematica, só lê o Dublin Core. O plugin
completa a descrição com os campos **ISAD(G)** que você registrou no
Archivematica, e repete isso sempre que os metadados mudarem lá.

```
metadata.csv (dc.* + isad.*) → Archivematica → AIP (METS) → DIP → AtoM
                                                   ↑                 ↓
                                     o plugin lê o METS do AIP e completa a descrição
```

O Archivematica é a fonte. Mude os metadados lá (reingestão) e sincronize no
AtoM.

## 2. Preparar o metadata.csv

### 2.1 Regras gerais

- Coluna ISAD = `isad.` + o nome exato da coluna do modelo CSV ISAD do AtoM
  (`isad.scopeAndContent`, `isad.arrangement`…).
- Ponha as colunas `dc.*` **antes** das `isad.*`.
- Linha `objects/` = o conjunto (vira a descrição intermediária no AtoM).
  Preencha sempre o `dc.title` nela.
- Uma linha por arquivo: `objects/arquivo.ext`.
- Linhas de pasta (`objects/pasta/`) **não** são aplicadas: o AtoM nunca usa
  metadados de pasta. Aparecem no relatório como "Rows skipped".

Exemplo:

```csv
filename,dc.title,dc.date,isad.levelOfDescription,isad.scopeAndContent,isad.subjectAccessPoints
objects/,Fotografias da Faculdade,1965,Dossiê,Fotografias de eventos.,
objects/foto1.jpg,Formatura de 1965,1965,Item,Cerimônia | colação de grau.,Formaturas|Ensino superior
```

### 2.2 Colunas sincronizadas (44)

| Tipo | Colunas |
|---|---|
| Texto | identifier, title, extentAndMedium, archivalHistory, acquisition, scopeAndContent, appraisal, accruals, arrangement, accessConditions, reproductionConditions, physicalCharacteristics, findingAids, locationOfOriginals, locationOfCopies, relatedUnitsOfDescription, descriptionIdentifier, institutionIdentifier, rules, sources, revisionHistory |
| Notas | languageNote, publicationNote, generalNote, archivistNote |
| Vocabulários | levelOfDescription, descriptionStatus, levelOfDetail, subjectAccessPoints, placeAccessPoints, genreAccessPoints, nameAccessPoints |
| Idiomas e escritas | language, script, languageOfDescription, scriptOfDescription |
| Eventos | eventActors, eventTypes, eventDates, eventStartDates, eventEndDates, eventActorHistories |
| Identificadores | alternativeIdentifiers, alternativeIdentifierLabels |

Não sincronizadas: legacyId, parentId, qubitParentSlug, accessionNumber,
repository, digitalObjectPath, digitalObjectURI, culture, publicationStatus,
physicalObjectName, physicalObjectLocation, physicalObjectType.

### 2.3 Como preencher

| Caso | Como |
|---|---|
| Vários valores numa lista | Separe com `\|` (`Formaturas\|Ensino superior`) ou repita a coluna. |
| Texto com `\|` | Em colunas de texto o `\|` é mantido. |
| Idiomas e escritas | Códigos do AtoM: `pt`, `en`, `pt_BR`, `Latn`. Não use `por`. |
| Datas de início e fim | `AAAA-MM-DD`. `eventDates` é texto livre (`c. 1965`). |
| Eventos | As colunas `event*` são lidas **por posição**: o 1º ator vai com o 1º tipo e a 1ª data. Use `\|\|` para deixar uma posição vazia. Sem tipo = Produção. |
| Quem produziu, filmou, acumulou | `isad.eventActors` + `isad.eventTypes` (o papel). |
| Pessoa de quem o documento fala | `isad.nameAccessPoints` (aparece como "Assunto"). |
| Identificadores alternativos | `isad.alternativeIdentifiers` e `isad.alternativeIdentifierLabels` com a mesma quantidade. |

### 2.4 Dublin Core e ISAD no mesmo campo

Se um `dc.*` e um `isad.*` caem no mesmo campo do AtoM, **vale o DC**
(o AtoM já o aplicou). Exemplos: `dc.title` × `isad.title`, `dc.description` ×
`isad.scopeAndContent`, `dc.subject` × `isad.subjectAccessPoints`. Com
`dc.creator` ou `dc.date`, o evento de produção do DC vale; os eventos ISAD de
outros tipos são acrescentados.

Exceção: um `isad.levelOfDescription` preenchido **sempre** substitui o nível
do AtoM.

### 2.5 Termos, autoridades e papéis

O plugin **nunca cria** termos, autoridades, papéis ou níveis sozinho. Um valor
que não existe no AtoM vira **termo pendente** (seção 5). Acentos contam:
"Brasilia" não acha "Brasília"; maiúsculas não contam.

### 2.6 structMap próprio (níveis de arranjo)

Para o AtoM criar níveis (Série → Dossiê → Item), ponha
`metadata/mets_structmap.xml` na transferência com
`TYPE="logical" LABEL="Hierarchical"`, cada `TYPE` igual a um nível que já
existe no AtoM, e os arquivos em `CONTENTIDS="objects/…"`. Modelo:
[docs/test-data/structmap/mets_structmap.xml](../../docs/test-data/structmap/mets_structmap.xml).
Nesse modo não há descrição intermediária, e um item sem `dc.title` fica com o
nome do arquivo como título.

## 3. Sincronizar

### 3.1 Botão

Na descrição, barra lateral, **Tarefas → Sincronizar metadados ISAD do
Archivematica**.

| Onde você clica | O que sincroniza |
|---|---|
| Item | só o item |
| Dossiê | o dossiê e os itens |
| Série ou fundo | tudo abaixo dele, de todos os AIPs |

Enquanto roda: "Sincronizando… 0:07". No fim, a página recarrega. "Última
sincronização" mostra quando foi a última a partir daquela descrição.

### 3.2 Linha de comando

Veja [INSTALL.pt_BR.md, seção 4](INSTALL.pt_BR.md#4-linha-de-comando-e-cron).
Use `--dry-run` para ver o que mudaria sem gravar.

### 3.3 Relatório

Cada sincronização fica em **Gerenciar → Tarefas**:

| Seção | Significa |
|---|---|
| Changes | o que foi alterado |
| Conflicts kept | diferenças mantidas pelas regras |
| Pending terms | valores sem termo no AtoM |
| Invalid values | códigos ou datas inválidos |
| Rows skipped | linhas sem descrição no AtoM (pastas, `objects/` sem intermediária) |
| Removed in Archivematica | colunas retiradas numa reingestão |

A descrição alterada ganha a linha "Updated via Archivematica sync on … by …"
no histórico de revisão.

## 4. Atualizar e remover valores

1. Archivematica → **Armazenamento arquivístico** → AIP → **Reingerir** →
   **Somente metadados**.
2. **Ingestão** → **Adicionar arquivos de metadados** → escolha o
   `metadata.csv` novo.
3. Aprove e espere o AIP ser guardado.
4. AtoM → botão de sincronização.

Para **remover** um valor, tire-o do `metadata.csv` da reingestão. O plugin
percebe a coluna que sumiu. O AtoM só apaga se a regra "Preenchido no AtoM,
esvaziado no Archivematica" estiver em **Apagar no AtoM**.

## 5. Termos pendentes de avaliação

**Gerenciar → Termos pendentes de avaliação (ISAD)**:

| Ação | Faz |
|---|---|
| Adicionar | cria o termo, autoridade ou papel no AtoM |
| Usar termo existente | liga o valor a um termo que já existe (fica lembrado) |
| Ignorar | o valor passa a ser ignorado (dá para desfazer nas definições) |
| Adicionar todos | adiciona tudo o que você pode criar |
| Sincronizar descrições afetadas | sincroniza as descrições com pendentes |

Depois de Adicionar ou Usar termo existente, sincronize para aplicar.

## 6. Definições

**Administração → Sincronização ISAD**.

### Regras de conflito

| Situação | Opções | Padrão |
|---|---|---|
| Valores diferentes | Atualizar a partir do Archivematica / Manter o valor do AtoM | Manter |
| Vazio no AtoM, preenchido no Archivematica | Preencher / Não preencher | Preencher |
| Preenchido no AtoM, esvaziado no Archivematica | Apagar no AtoM / Manter | Manter |

Valores iguais nunca são alterados. Colunas que nunca estiveram no
`metadata.csv` nunca são mexidas.

### Permissões

Escolha os grupos que podem **alterar as definições** e os que podem **rodar o
plugin**. Administradores sempre podem. Rodar também exige permissão do AtoM
para editar a descrição; adicionar termos exige permissão para criá-los.
Grupos novos aparecem na lista assim que criados.

Também aqui: listas de **mapeamentos de termos** (Remover) e **termos
ignorados** (Deixar de ignorar).

## 7. Limites conhecidos

- Metadados de pasta não são aplicados (o AtoM nunca os usa).
- Os níveis criados por um structMap próprio ou arranjo não recebem metadados.
- Só o idioma de origem da descrição é sincronizado; traduções não.
- Na tradução pt_BR do AtoM, dois papéis se chamam "Produção"; use o nome em
  inglês (`Creation`) em `isad.eventTypes`.
- Uma remoção só é percebida numa reingestão; a primeira ingestão nunca apaga.

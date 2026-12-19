# Ordem de Serviço — versão 1.0.0

Plugin WordPress para criar, gerenciar, compartilhar e emitir (PDF) Ordens de Serviço, pelo painel ou por um bot do Telegram.

**Requisitos:** WordPress 6.0+, PHP 8.1+, MySQL/MariaDB (InnoDB), extensões `mbstring`, `dom`, `gd`, `curl`. Bibliotecas incluídas em `vendor/` (Composer): `dompdf/dompdf` 3.1.0 e `longman/telegram-bot` 0.83.1.

## 1. Instalação
1. **Plugins → Adicionar novo → Enviar plugin**, selecione `ordem-servico-1.0.0.zip` e ative.
   (Via FTP/cPanel: envie a pasta `ordem-servico/` para `wp-content/plugins/` e ative.)
2. A ativação cria as tabelas `{prefixo}os_ordens`, `{prefixo}os_servicos` e as tabelas internas do bot (`{prefixo}os_tg_*`), a pasta protegida `wp-content/uploads/ordens-servico/` e as capacidades do administrador.
3. Em **Ordens de Serviço → Configurações**, informe empresa, logotipo, telefone, e-mail, endereço, observações padrão e rodapé do PDF.
4. Se já existir um `vendor/` seu na pasta do plugin, mantenha-o ao atualizar por FTP (copie os demais arquivos). Pelo painel, o `vendor/` do pacote substitui o anterior.

## 2. Bot do Telegram
1. No Telegram, fale com **@BotFather**, `/newbot`, e copie o token.
2. **Ordens de Serviço → Integração Telegram**: cole o token (é validado no Telegram e salvo criptografado), marque *Ativar* e salve.
3. O site precisa responder em **HTTPS** com certificado válido.
4. Clique em **Configurar webhook**. Isso registra a URL `…/wp-json/ordem-servico/v1/telegram` com segredo (cabeçalho `X-Telegram-Bot-Api-Secret-Token`), entrega sequencial e o menu de comandos. Use **Verificar status** para ver pendências/erros.
5. **Usuários autorizados:** informe os IDs numéricos do Telegram (um por linha). Quem não estiver na lista, ao falar com o bot, recebe o próprio ID para que você o cadastre. Somente conversas privadas são aceitas; a autorização é revalidada em cada comando, etapa e botão.

Comandos: `/start`, `/nova_os`, `/listar_os`, `/consultar_os [número]`, `/cancelar`, `/ajuda`.
Fluxo `/nova_os`: cliente → serviços (adicionar outro / finalizar) → valor total (aceita `150`, `150,00`, `1.500,00`) → resumo → **Confirmar OS**. O bot salva, gera o PDF, envia o link público e o documento. Reenvios/cliques duplicados não geram OS duplicada (chave de idempotência por conversa).

## 3. Permissões
Capacidades próprias (concedidas ao administrador): `os_manage_orders` (ver/criar/editar/PDF/compartilhar), `os_delete_orders` (excluir) e `os_manage_settings` (configurações e Telegram). Para outros perfis, conceda-as com um plugin de papéis ou `wp user add-cap USUARIO os_manage_orders`.

## 4. Link público e PDF
- URL: `/ordem-servico/{token}/` (token aleatório de 192 bits); PDF em `/ordem-servico/{token}/pdf/`. Página somente leitura, responsiva, com Open Graph e botões WhatsApp, Telegram, Facebook, compartilhamento nativo e copiar link.
- **Renovar link** invalida o endereço anterior; **Revogar link** desativa o acesso público sem excluir a OS.
- O PDF é reaproveitado enquanto a OS não mudar (hash do conteúdo), é gerado com bloqueio contra concorrência e nunca é gerado por visita à página pública. Alterar logotipo/dados da empresa **não** refaz PDFs antigos: use **Regenerar PDF** na OS.
- Limpeza diária (WP-Cron): PDFs órfãos/temporários com mais de 24 h e logs com mais de 90 dias.

## 5. Servidor
- Apache/LiteSpeed (cPanel): a pasta de PDFs já inclui `.htaccess` que bloqueia acesso direto e execução de scripts.
- **Nginx** não lê `.htaccess`; adicione: `location ^~ /wp-content/uploads/ordens-servico/ { deny all; }`
- Os arquivos têm nomes imprevisíveis (`os-000123-<16 hex>.pdf`) e são entregues somente via PHP, com validação de token.

## 6. Testes sugeridos
1. Criar uma OS em **Nova Ordem de Serviço** com 2+ serviços e valor `1.500,00`; abrir o PDF (sem preços por serviço, total em destaque).
2. Abrir o link público em janela anônima; testar compartilhar e copiar link.
3. Editar o valor (PDF novo) e apenas o status (mesmo PDF).
4. Renovar e revogar o link; confirmar que o anterior retorna 404.
5. No Telegram: `/nova_os` completo, `/listar_os`, `/consultar_os 1`; testar com um usuário não autorizado.
6. Confirmar duas vezes o mesmo resumo (a segunda não cria outra OS).

## 7. Estrutura
```
ordem-servico/
├── ordem-servico.php · uninstall.php · composer.json · LEIA-ME.md · vendor/
├── includes/   (activator, database, orders, pdf, plugin, public, security, settings, storage, logger, telegram)
├── admin/      (class-os-admin.php, views/, assets/)
├── public/     (templates/order-public.php, assets/)
├── pdf/templates/order-template.php
└── telegram/   (commands/, conversations/NewOrderConversation.php, callbacks/OrderCallback.php, Support.php, PsrLogger.php)
```
Observação: os comandos seguem a convenção da biblioteca (classe `NovaOsCommand` ⇒ `/nova_os`). O webhook usa a REST API do WordPress em vez de um `webhook.php` avulso (não depende do caminho do `wp-load.php`).

## 8. Desinstalação
Por padrão **os dados são preservados**. Para apagar ordens, tabelas, PDFs e configurações ao excluir o plugin, marque a opção em *Configurações → Desinstalação* antes de excluí-lo.

## 9. Melhorias futuras
Anexos/fotos na OS, assinatura digital, envio do PDF por e-mail/WhatsApp API, exportação CSV, relatórios por período, modelos de serviços, notificação de mudança de status, purga programada de dados antigos das tabelas internas do bot.

## Changelog
**1.0.0** — Versão inicial.

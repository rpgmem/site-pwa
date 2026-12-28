=== Site PWA ===

Transforma o site em um app instalável: um ícone na tela inicial, uma estrutura de app para quem está conectado e telas que outros plugins registram.

== Description ==

O Site PWA torna um site WordPress instalável no celular ou no computador, como um app com ícone e janela próprios. Quem está conectado abre a estrutura do app, e outros plugins acrescentam suas telas a ela por um contrato de registro.

Configurações → Site PWA liga o app; até lá ele fica desligado. Ele pode ser ligado primeiro só para testadores: as contas listadas e os administradores do site recebem o app, o banner e a página de instalação, com uma faixa de modo de teste, enquanto para os demais os endereços do app não são encontrados e nenhum navegador oferece instalar. Links de convite permitem que as pessoas entrem no teste por conta própria: quem abre um e entra com a própria conta passa a ser testador até o convite ser revogado. Configurações → Site PWA → Uso do app conta quem abriu o app instalado nos últimos 7, 30 e 90 dias, por tipo de aparelho, e lista essas pessoas com exportação em CSV; conta acessos, não instalações, porque o celular nunca avisa o site que o app foi removido. Por pessoa, o site guarda só a data do último acesso e o tipo de aparelho, que entram na exportação e na exclusão de dados pessoais do WordPress. Configurações → Site PWA → Diagnóstico verifica o que o app precisa do site e do servidor (HTTPS, as regras de endereço, o service worker de outro plugin, OpenSSL e WP-Cron para as notificações) e, quando pedido, consulta o manifesto e o worker como um celular faria, dizendo o que fazer em cada problema. O app é para usuários conectados: abre na sua própria estrutura, independente do tema, com a tela inicial e a conta, e o login do WordPress ganha a aparência do app dentro do app instalado. "Esqueceu sua senha?" também pede o link de redefinição dentro do app; o link chega por e-mail, e a nova senha é escolhida na tela do WordPress, que depois leva de volta ao app. Um post ou página abre dentro do app em `/app/?p=ID`; Compartilhar e Copiar link entregam o endereço normal no site, e uma página feita com construtor de páginas ou modelo de página abre no site. A cor de destaque e os cantos do app vêm das próprias configurações ou, em Aparência, do design de outro plugin: o Design Público do Free Form Certificate já vem incluído. Claro ou escuro segue o Modo Escuro do Free Form Certificate por padrão, para o cabeçalho e o menu do app combinarem com as telas dentro deles; também pode ser sempre claro, sempre escuro ou seguir o aparelho, e cada pessoa pode mudar isso no próprio celular em Mais → Preferências (Automático, Escuro ou Claro). Em Mais → Preferências → Leitura, cada pessoa também escolhe um texto maior no próprio celular (quatro passos, até 150%, que as telas de outros plugins também seguem) e pode ligar um botão Ouvir, desligado por padrão, que lê um post ou uma página com a voz do próprio celular no idioma do site, então nada é enviado a lugar algum, e um Alto contraste, preto no branco ou branco no preto com bordas mais grossas, que o Automático liga quando o celular está configurado para aumentar o contraste. As barras de status e de navegação do celular também acompanham: a cor de destaque no tema claro, o fundo escuro no tema escuro. Outros plugins adicionam suas telas ao app pela action `site_pwa_register_screens`: a navegação inferior tem Início, até três delas e Mais, e cada tela aparece só para quem pode abri-la. O item em destaque no meio da barra é uma configuração: Automático (a tela que um plugin oferece para ele, ou o Início), Nenhum, Início ou qualquer tela da barra. No celular, a tela inicial do app convida para instalá-lo (o botão do próprio navegador no Android, os dois passos no iPhone), e os visitantes veem a faixa "Instalar" no site, que leva a uma página de instalação pública em `/app/install/`, sem login: um toque no Android, os passos do Compartilhar no iPhone no Safari, Chrome, Edge ou Firefox, e "Abrir o app" onde ele já está instalado. A frase da faixa e a da página de instalação são configuráveis. A janela de instalação maior que o Chrome mostra no Android pode trazer uma descrição do app (por padrão, a descrição do site) e até oito capturas de tela escolhidas na Biblioteca de mídia. Nem o cartão nem a faixa aparecem no computador ou dentro do app instalado. A tela inicial mostra os posts mais recentes do site (três por padrão, de 0 a 10) e as páginas escolhidas nas configurações, e Mais → Notícias lista todos os posts, dez por página por padrão; as configurações escolhem as categorias das notícias e a ordem delas na tela Notícias, tags opcionais que as restringem, se os posts fixados vêm primeiro, se a data e a categoria aparecem abaixo de cada título e se cada página abre no site. Plugins ocultos no app deixam fora do app os estilos, os scripts e o que um plugin acrescenta à página ou a um post (uma barra de compartilhamento, um widget de chat), enquanto o site continua como está. Notificações push, desligadas até um administrador ligá-las, chegam ao app instalado mesmo fechado: cada pessoa as ativa em cada aparelho em Mais → Preferências e escolhe quais tipos quer receber (a partir da terceira abertura do app instalado, a tela inicial também convida a ativá-las, e Agora não deixa o convite quieto por 30 dias), Mais → Notificações guarda as últimas 30 notificações enviadas a cada pessoa, com as novas marcadas, para que uma notificação apagada do celular possa ser encontrada de novo, Uso do app conta quantas notificações foram enviadas e abertas por tipo, guardando só os totais diários, outros plugins as enviam pela ação `site_pwa_push`, um post novo nas categorias escolhidas em Notificações envia uma com o título e a imagem destacada dele, Ferramentas → Aviso do app envia uma manualmente para todos, um perfil ou os testadores, opcionalmente só para os grupos que outro plugin oferece (como os públicos-alvo do Free Form Certificate), na hora ou depois, dentro de um limite diário, e o próprio site cifra cada uma (Web Push com VAPID), sem serviço externo. O app fica em `/app/` (alterável pelo filtro `site_pwa_app_prefix`), com o ícone do site de Configurações → Geral, o do plugin ou um PNG escolhido na Biblioteca de Mídia na tela inicial, do qual o site desenha ícones quadrados sem esticar uma imagem que não é quadrada; um ícone do site ou personalizado desenhado com margem de segurança pode ser marcado como adaptável (maskable), para o Android preencher o formato do lançador em vez de desenhar um círculo branco em volta; um ícone com fundo transparente pode, em vez disso, ser desenhado pelo site sobre uma cor de fundo própria, e o site também desenha as telas de abertura do iPhone e do iPad a partir do ícone, para o app instalado não abrir numa tela em branco. Uma cor de destaque clara demais para ser lida como texto é escurecida onde é texto ou ícone, e mantida exata onde é fundo. Um toque longo no ícone do app instalado oferece atalhos para as telas da barra inferior e Notícias, e o ícone mostra uma contagem do que está pendente, que outros plugins fornecem por `site_pwa_badge`. Sem conexão, o app mostra uma página offline. No app instalado, puxar a tela para baixo a partir do topo a recarrega. As telas do app chegam nas versões seguintes.

== Installation ==

1. Baixe o `site-pwa-X.Y.Z.zip` do release mais recente no GitHub.
2. No WordPress, vá em Plugins → Adicionar novo → Enviar plugin, escolha o zip e ative.

== Screenshots ==

1. A tela inicial do app: a saudação, o que está pendente, as últimas notícias e as páginas escolhidas.
2. Uma tela registrada por outro plugin, desenhada dentro do app com seu lugar na navegação inferior.
3. Mais: a pessoa, os serviços que não cabem na navegação inferior, Preferências, Notificações e Notícias.
4. Notícias, das categorias escolhidas pelo administrador.
5. Um post aberto dentro do app, com Copiar link e Abrir no site.
6. Notificações: o que o site enviou a esta pessoa, guardado mesmo quando nenhum aparelho recebeu.
7. Preferências: aparência, bloqueio de tela, tamanho do texto, contraste e Ler em voz alta, só neste aparelho.
8. A tela inicial no tema escuro.
9. O login do próprio app, que entra pelo WordPress.
10. A faixa "Instalar" nas páginas do site, no celular.
11. O convite para instalar no Android: o botão de instalação do próprio navegador.
12. A página de instalação no iPhone: os três passos no Safari.
13. Configurações → Site PWA → Geral: quem pode usar o app e os testadores.
14. Design: o nome, as cores e o visual do app.
15. Links de convite: links que permitem entrar como testador, com uso e validade.
16. Uso do app: quem abriu o app instalado, por aparelho, e as notificações enviadas e abertas.
17. Ferramentas → Aviso do app: um aviso enviado à mão para quem usa o app.
18. Diagnóstico: o que o app precisa do site e do servidor.
19. Documentação: cada configuração explicada dentro do painel.

== Outros service workers ==

O navegador mantém um service worker por raiz de site, então o do app e o de outro plugin (OneSignal, SuperPWA, PWA for WP, o plugin PWA) se substituiriam a cada visita. Três desfechos:

* **Nenhum outro worker:** basta ligar o app.
* **Outro plugin registra um:** Configurações → Site PWA o nomeia e o app fica desligado. Desative esse plugin ou confirme a substituição, que interrompe o worker dele. A tela também lista os workers que o seu próprio navegador já tem para o site.
* **Um serviço de push que precisa continuar funcionando:** ele pode dividir a raiz. O script dele, neste site, é carregado primeiro pelo worker do app quando devolvido pelo filtro `site_pwa_sw_imports`; um serviço de push também pode carregar o worker do app dentro do seu com `importScripts( '/site-pwa-sw.js' )`.

== Logout forçado ==

Alguns plugins de segurança desconectam todos os usuários um tempo fixo depois do último login, o que encerraria o login longo do app. Com Configurações → Site PWA → Geral → Outros plugins → Logout forçado ligado, uma sessão aberta no app fica fora dessa regra e passa a exigir o bloqueio do app; as sessões no computador continuam seguindo a regra do plugin. Tratado hoje: All-In-One Security (AIOS), pelo filtro `aios_get_last_login_time`. Uma sessão aberta antes de ligar a opção precisa de mais um login no app.

== O app enxuto ==

O app carrega só os plugins de que precisa, num tema mínimo próprio, de propósito. Nas telas dele, o Site PWA carrega a si mesmo, os plugins que adicionam telas ao app e os movidos para Configurações → Site PWA → Geral → Outros plugins → Carregam no app; nenhum outro plugin roda ali, nem o tema do site, seja ele qual for. Por isso, o que o app precisar mora num plugin, nunca num tema. A navegação comum do site, o tema e os plugins não mudam, e o login do app, um post ou página aberto no app, a API REST e o admin-ajax continuam carregando todos os plugins e o tema do site. As telas do app nunca vão para o cache, porque podem conter dados pessoais, então isso deixa cada uma rápida e leve em hospedagem compartilhada. Precisa de um arquivo, `site-pwa-lean.php`, que o plugin grava em `wp-content/mu-plugins` e remove ao ser desativado; se essa pasta não puder ser gravada, o app carrega tudo e o Diagnóstico diz o que pedir à hospedagem. Carregar só o que o app precisa (plugins e tema) desliga isso.

== Privacidade ==

O plugin mantém as próprias configurações, a revisão das suas regras de URL e um cache do release mais recente no GitHub. Por conta, e só depois que o recurso é usado, guarda também quando e em que tipo de aparelho (Android, iOS ou computador) o app instalado foi aberto pela última vez, as inscrições de notificação de cada aparelho com os tipos de aviso que a pessoa quer e os últimos avisos enviados a ela. Esses dados entram na exportação e na exclusão de dados pessoais do WordPress e saem junto com a conta; tudo é apagado junto com o plugin. No navegador, o service worker do app guarda em cache só a página offline, a página de site fora do ar e a folha de estilo do app: nunca uma página, então nada do que um usuário conectado vê fica no aparelho.

A trava do app também não guarda nada no servidor: o celular guarda a credencial com que destrava (uma chave de acesso do site, no gerenciador de senhas do celular), e o app guarda no navegador apenas o id dessa credencial e quando foi visto por último.

As estatísticas, desligadas até um administrador ligá-las com um ID de métrica do GA4, carregam o Google Analytics só nas telas do app, enviando o endereço da tela e nunca a conta, e só no aparelho que compartilha estatísticas de uso (Mais → Preferências; o administrador escolhe o que vale antes de a pessoa decidir). Um aparelho que não compartilha não carrega nada do Google; a escolha fica no cookie `site_pwa_stats`, e os recursos de publicidade ficam desligados.

== Changelog ==

O histórico completo de cada versão está no [CHANGELOG.md](https://github.com/rpgmem/site-pwa/blob/main/CHANGELOG.md).

== Upgrade Notice ==

= 1.10.0 =
O push chega a visitantes sem conta, Chrome e Edge no computador instalam pelo botão da página de instalação, navegadores de apps e os que não instalam são levados aonde o app instala, e os ícones ficam quadrados sem esticar. Detalhes no CHANGELOG.md.

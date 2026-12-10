<?php

/**
 * One-click connection to Blokbay ("Connect with Blokbay" and "start with just a wallet") and status panel.
 *
 * Framework-neutral copy of plugins/php-shared/BlokbayConnect.php.tpl (written by scripts/php-shared-sync.py: do not edit
 * here). The platform code stores the state, the keys and the date of the last signed event; this class talks to Blokbay,
 * checks the answers and builds the HTML of the settings page.
 *
 * Flow A: connectUrl() -> https://blokbay.com/connect (sign in, confirm the wallet) -> return URL of the platform with
 * code and state -> checkReturn() and token() (PKCE: the verifier never leaves this site before the exchange).
 * Flow B: express() creates a new Blokbay account for the email and the wallet (never an existing account).
 */
if (!class_exists('Blokbay_HostbillConnect', false)) {
class Blokbay_HostbillConnect
{
    public const DEFAULT_BASE = 'https://blokbay.com';
    public const WALLET_GUIDE = 'https://blokbay.com/guides/which-wallet-receive-crypto-payments-seller';

    /** @var string */
    private $base;
    /** @var string */
    private $lang;
    /** @var callable|null */
    private $transport;

    /**
     * Translations of the texts below (English is the key), written by scripts/php-shared-sync.py from
     * plugins/wordpress-shared/connect-i18n.json for the languages of this plugin.
     *
     * @var array
     */
    private static $i18n = [
        'it_IT' => [
            'Sorry, you are not allowed to do that.' => 'Non hai i permessi per farlo.',
            'OK:' => 'A posto:',
            'To do:' => 'Da fare:',
            'Blokbay does not accept the saved secret key (it was replaced or mistyped): payments cannot be created.' => 'Blokbay non accetta la chiave segreta salvata (è stata sostituita o è scritta male): i pagamenti non si possono creare.',
            'Connect again' => 'Collega di nuovo',
            'Connected: the API keys are valid.' => 'Collegato: le chiavi API sono valide.',
            'Wallet set: your customers can pay with %s.' => 'Wallet impostato: i tuoi clienti possono pagare con %s.',
            'No wallet address yet: customers cannot pay until you add the address where you want to be paid.' => 'Manca l\'indirizzo del wallet: i clienti non possono pagare finché non aggiungi l\'indirizzo dove vuoi essere pagato.',
            'Add your wallet' => 'Aggiungi il tuo wallet',
            'Payment notifications are not set up: Blokbay does not know the address of this site, so payments are confirmed only when the customer comes back.' => 'Gli avvisi di pagamento non sono impostati: Blokbay non conosce l\'indirizzo di questo sito, quindi i pagamenti risultano confermati solo quando il cliente torna sul sito.',
            'Payment notifications go to another site (%s), not to this site.' => 'Gli avvisi di pagamento vanno a un altro sito (%s), non a questo.',
            'Payment notifications work: last event received on %s.' => 'Gli avvisi di pagamento funzionano: ultimo evento ricevuto il %s.',
            'No payment notification has reached this site yet. Send a test event from your Blokbay dashboard and reload this page.' => 'Nessun avviso di pagamento è ancora arrivato a questo sito. Manda un evento di prova dal pannello Blokbay e ricarica la pagina.',
            'Send a test event' => 'Manda un evento di prova',
            'Last payment received: %1$s %2$s on %3$s.' => 'Ultimo pagamento ricevuto: %1$s %2$s il %3$s.',
            'No payment received yet. Make a real test payment of 1 USD and watch it arrive in your wallet.' => 'Ancora nessun pagamento ricevuto. Fai un pagamento di prova vero da 1 USD e guardalo arrivare nel tuo wallet.',
            'Status' => 'Stato',
            'Make a 1 USD test payment' => 'Fai un pagamento di prova da 1 USD',
            'Your site is connected to Blokbay: the keys and the payment notifications are set up.' => 'Il tuo sito è collegato a Blokbay: chiavi e avvisi di pagamento sono impostati.',
            'Crypto payments are active and go straight to your wallet. We created your Blokbay account: check your inbox to open your dashboard.' => 'I pagamenti in crypto sono attivi e arrivano dritti al tuo wallet. Abbiamo creato il tuo account Blokbay: controlla la posta per aprire il tuo pannello.',
            'The connection was cancelled. Nothing was changed.' => 'Il collegamento è stato annullato. Non è cambiato nulla.',
            'The connection could not be verified (it expired or was started in another browser). Click the button again.' => 'Non è stato possibile verificare il collegamento (è scaduto o è partito da un altro browser). Premi di nuovo il pulsante.',
            'Blokbay could not complete the connection. Try again in a minute, or paste your API keys in the advanced settings.' => 'Blokbay non è riuscito a completare il collegamento. Riprova tra un minuto, oppure incolla le chiavi API nelle impostazioni avanzate.',
            'This email already has a Blokbay account. Use "Connect with Blokbay" to connect this site to it.' => 'Questa email ha già un account Blokbay. Usa "Collega con Blokbay" per collegare questo sito a quell\'account.',
            'Too many activations from here right now. Use "Connect with Blokbay" instead, or try again later.' => 'Troppe attivazioni da qui in questo momento. Usa "Collega con Blokbay", oppure riprova più tardi.',
            'The wallet address is not valid: paste an EVM address (0x followed by 40 characters).' => 'L\'indirizzo del wallet non è valido: incolla un indirizzo EVM (0x seguito da 40 caratteri).',
            'Enter a valid email address.' => 'Inserisci un indirizzo email valido.',
            'One-click activation needs a public https address for this site. Paste your API keys in the advanced settings instead.' => 'L\'attivazione in un clic richiede un indirizzo https pubblico per questo sito. Incolla invece le chiavi API nelle impostazioni avanzate.',
            'Connect with Blokbay' => 'Collega con Blokbay',
            'Connected to Blokbay' => 'Collegato a Blokbay',
            'Blokbay account: %s' => 'Account Blokbay: %s',
            'Open the Blokbay dashboard' => 'Apri il pannello Blokbay',
            'Connect with Blokbay in one click' => 'Collega con Blokbay in un clic',
            'Sign in to Blokbay (or create your account), confirm the wallet where you want to be paid and come back here: the keys and the payment notifications are set up for you. Nothing to copy.' => 'Accedi a Blokbay (o crea il tuo account), conferma il wallet dove vuoi essere pagato e torni qui: chiavi e avvisi di pagamento si impostano da soli. Niente da copiare.',
            'Or start with just a wallet' => 'Oppure parti con il solo wallet',
            'Enter the wallet address where you want to be paid and your email. Payments work right away and go straight to that wallet; we create your Blokbay account and email you the link to your dashboard.' => 'Scrivi l\'indirizzo del wallet dove vuoi essere pagato e la tua email. I pagamenti funzionano subito e arrivano dritti a quel wallet; creiamo il tuo account Blokbay e ti mandiamo per email il link al tuo pannello.',
            'Wallet address (EVM: Ethereum, Polygon, BNB Chain, Base, Arbitrum)' => 'Indirizzo del wallet (EVM: Ethereum, Polygon, BNB Chain, Base, Arbitrum)',
            'Email' => 'Email',
            'Activate' => 'Attiva',
            'Only the public address: Blokbay never asks for private keys or recovery phrases. Already have a Blokbay account? Use "Connect with Blokbay".' => 'Solo l\'indirizzo pubblico: Blokbay non chiede mai chiavi private né frasi di recupero. Hai già un account Blokbay? Usa "Collega con Blokbay".',
            'No wallet yet? Create one in 2 minutes.' => 'Non hai un wallet? Crealo in 2 minuti.',
            'Do not use the deposit address of an exchange: use a wallet whose keys you hold.' => 'Non usare l\'indirizzo di deposito di un exchange: usa un wallet di cui hai tu le chiavi.',
            'Which wallet to choose' => 'Quale wallet scegliere',
            'Advanced settings: API keys (for developers)' => 'Impostazioni avanzate: chiavi API (per sviluppatori)',
            'These fields are filled in automatically when you connect. Paste keys by hand only if you manage them yourself.' => 'Questi campi si compilano da soli quando colleghi il sito. Incolla le chiavi a mano solo se le gestisci tu.',
            'Check connection' => 'Verifica collegamento',
            'The plugin contacts blokbay.com only when you press a button: this one checks the saved keys and shows the status.' => 'Il plugin contatta blokbay.com solo quando premi un pulsante: questo controlla le chiavi salvate e mostra lo stato.',
            'Blokbay could not be reached, so the status cannot be shown. Try again in a minute.' => 'Non è stato possibile raggiungere Blokbay, quindi lo stato non si può mostrare. Riprova tra un minuto.',
        ],
        'fr_FR' => [
            'Sorry, you are not allowed to do that.' => 'Désolé, tu n\'as pas l\'autorisation de faire cela.',
            'OK:' => 'OK :',
            'To do:' => 'À faire :',
            'Blokbay does not accept the saved secret key (it was replaced or mistyped): payments cannot be created.' => 'Blokbay n\'accepte pas la clé secrète enregistrée (elle a été remplacée ou mal saisie) : les paiements ne peuvent pas être créés.',
            'Connect again' => 'Reconnecter',
            'Connected: the API keys are valid.' => 'Connecté : les clés API sont valides.',
            'Wallet set: your customers can pay with %s.' => 'Wallet configuré : tes clients peuvent payer avec %s.',
            'No wallet address yet: customers cannot pay until you add the address where you want to be paid.' => 'Pas encore d\'adresse de wallet : les clients ne peuvent pas payer tant que tu n\'as pas ajouté l\'adresse où tu veux être payé.',
            'Add your wallet' => 'Ajouter ton wallet',
            'Payment notifications are not set up: Blokbay does not know the address of this site, so payments are confirmed only when the customer comes back.' => 'Les notifications de paiement ne sont pas configurées : Blokbay ne connaît pas l\'adresse de ce site, les paiements ne sont donc confirmés que lorsque le client revient.',
            'Payment notifications go to another site (%s), not to this site.' => 'Les notifications de paiement vont vers un autre site (%s), pas vers celui-ci.',
            'Payment notifications work: last event received on %s.' => 'Les notifications de paiement fonctionnent : dernier événement reçu le %s.',
            'No payment notification has reached this site yet. Send a test event from your Blokbay dashboard and reload this page.' => 'Aucune notification de paiement n\'est encore arrivée sur ce site. Envoie un événement de test depuis ton tableau de bord Blokbay et recharge cette page.',
            'Send a test event' => 'Envoyer un événement de test',
            'Last payment received: %1$s %2$s on %3$s.' => 'Dernier paiement reçu : %1$s %2$s le %3$s.',
            'No payment received yet. Make a real test payment of 1 USD and watch it arrive in your wallet.' => 'Aucun paiement reçu pour l\'instant. Fais un vrai paiement de test de 1 USD et regarde-le arriver sur ton wallet.',
            'Status' => 'État',
            'Make a 1 USD test payment' => 'Faire un paiement de test de 1 USD',
            'Your site is connected to Blokbay: the keys and the payment notifications are set up.' => 'Ton site est connecté à Blokbay : les clés et les notifications de paiement sont configurées.',
            'Crypto payments are active and go straight to your wallet. We created your Blokbay account: check your inbox to open your dashboard.' => 'Les paiements en crypto sont actifs et arrivent directement sur ton wallet. Nous avons créé ton compte Blokbay : consulte ta boîte mail pour ouvrir ton tableau de bord.',
            'The connection was cancelled. Nothing was changed.' => 'La connexion a été annulée. Rien n\'a été modifié.',
            'The connection could not be verified (it expired or was started in another browser). Click the button again.' => 'La connexion n\'a pas pu être vérifiée (elle a expiré ou a été lancée dans un autre navigateur). Clique à nouveau sur le bouton.',
            'Blokbay could not complete the connection. Try again in a minute, or paste your API keys in the advanced settings.' => 'Blokbay n\'a pas pu terminer la connexion. Réessaie dans une minute, ou colle tes clés API dans les réglages avancés.',
            'This email already has a Blokbay account. Use "Connect with Blokbay" to connect this site to it.' => 'Cet email a déjà un compte Blokbay. Utilise « Connect with Blokbay » pour y connecter ce site.',
            'Too many activations from here right now. Use "Connect with Blokbay" instead, or try again later.' => 'Trop d\'activations depuis ici pour le moment. Utilise plutôt « Connect with Blokbay », ou réessaie plus tard.',
            'The wallet address is not valid: paste an EVM address (0x followed by 40 characters).' => 'L\'adresse du wallet n\'est pas valide : colle une adresse EVM (0x suivi de 40 caractères).',
            'Enter a valid email address.' => 'Saisis une adresse email valide.',
            'One-click activation needs a public https address for this site. Paste your API keys in the advanced settings instead.' => 'L\'activation en un clic nécessite une adresse https publique pour ce site. Colle plutôt tes clés API dans les réglages avancés.',
            'Connect with Blokbay' => 'Connect with Blokbay',
            'Connected to Blokbay' => 'Connecté à Blokbay',
            'Blokbay account: %s' => 'Compte Blokbay : %s',
            'Open the Blokbay dashboard' => 'Ouvrir le tableau de bord Blokbay',
            'Connect with Blokbay in one click' => 'Connecte-toi à Blokbay en un clic',
            'Sign in to Blokbay (or create your account), confirm the wallet where you want to be paid and come back here: the keys and the payment notifications are set up for you. Nothing to copy.' => 'Connecte-toi à Blokbay (ou crée ton compte), confirme le wallet sur lequel tu veux être payé et reviens ici : les clés et les notifications de paiement se configurent toutes seules. Rien à copier.',
            'Or start with just a wallet' => 'Ou commence avec un simple wallet',
            'Enter the wallet address where you want to be paid and your email. Payments work right away and go straight to that wallet; we create your Blokbay account and email you the link to your dashboard.' => 'Saisis l\'adresse du wallet sur lequel tu veux être payé et ton email. Les paiements fonctionnent tout de suite et arrivent directement sur ce wallet ; nous créons ton compte Blokbay et t\'envoyons par email le lien vers ton tableau de bord.',
            'Wallet address (EVM: Ethereum, Polygon, BNB Chain, Base, Arbitrum)' => 'Adresse du wallet (EVM : Ethereum, Polygon, BNB Chain, Base, Arbitrum)',
            'Email' => 'Email',
            'Activate' => 'Activer',
            'Only the public address: Blokbay never asks for private keys or recovery phrases. Already have a Blokbay account? Use "Connect with Blokbay".' => 'Seulement l\'adresse publique : Blokbay ne demande jamais de clés privées ni de phrases de récupération. Tu as déjà un compte Blokbay ? Utilise « Connect with Blokbay ».',
            'No wallet yet? Create one in 2 minutes.' => 'Pas encore de wallet ? Crées-en un en 2 minutes.',
            'Do not use the deposit address of an exchange: use a wallet whose keys you hold.' => 'N\'utilise pas l\'adresse de dépôt d\'un exchange : utilise un wallet dont tu détiens les clés.',
            'Which wallet to choose' => 'Quel wallet choisir',
            'Advanced settings: API keys (for developers)' => 'Réglages avancés : clés API (pour les développeurs)',
            'These fields are filled in automatically when you connect. Paste keys by hand only if you manage them yourself.' => 'Ces champs se remplissent automatiquement lors de la connexion. Ne colle les clés à la main que si tu les gères toi-même.',
            'Check connection' => 'Vérifier la connexion',
            'The plugin contacts blokbay.com only when you press a button: this one checks the saved keys and shows the status.' => 'L’extension contacte blokbay.com uniquement quand vous appuyez sur un bouton : celui-ci vérifie les clés enregistrées et affiche l’état.',
            'Blokbay could not be reached, so the status cannot be shown. Try again in a minute.' => 'Blokbay n’a pas pu être joint, l’état ne peut donc pas être affiché. Réessayez dans une minute.',
        ],
        'de_DE' => [
            'Sorry, you are not allowed to do that.' => 'Du bist leider nicht berechtigt, das zu tun.',
            'OK:' => 'OK:',
            'To do:' => 'Zu erledigen:',
            'Blokbay does not accept the saved secret key (it was replaced or mistyped): payments cannot be created.' => 'Blokbay akzeptiert den gespeicherten geheimen Schlüssel nicht (er wurde ersetzt oder falsch eingegeben): Zahlungen können nicht erstellt werden.',
            'Connect again' => 'Erneut verbinden',
            'Connected: the API keys are valid.' => 'Verbunden: Die API-Schlüssel sind gültig.',
            'Wallet set: your customers can pay with %s.' => 'Wallet eingerichtet: Deine Kunden können mit %s bezahlen.',
            'No wallet address yet: customers cannot pay until you add the address where you want to be paid.' => 'Noch keine Wallet-Adresse: Kunden können erst bezahlen, wenn du die Adresse hinzufügst, an die du bezahlt werden möchtest.',
            'Add your wallet' => 'Wallet hinzufügen',
            'Payment notifications are not set up: Blokbay does not know the address of this site, so payments are confirmed only when the customer comes back.' => 'Zahlungsbenachrichtigungen sind nicht eingerichtet: Blokbay kennt die Adresse dieser Website nicht, daher werden Zahlungen erst bestätigt, wenn der Kunde zurückkehrt.',
            'Payment notifications go to another site (%s), not to this site.' => 'Zahlungsbenachrichtigungen gehen an eine andere Website (%s), nicht an diese.',
            'Payment notifications work: last event received on %s.' => 'Zahlungsbenachrichtigungen funktionieren: letztes Ereignis empfangen am %s.',
            'No payment notification has reached this site yet. Send a test event from your Blokbay dashboard and reload this page.' => 'Bisher ist keine Zahlungsbenachrichtigung auf dieser Website angekommen. Sende ein Testereignis aus deinem Blokbay-Dashboard und lade diese Seite neu.',
            'Send a test event' => 'Testereignis senden',
            'Last payment received: %1$s %2$s on %3$s.' => 'Letzte Zahlung erhalten: %1$s %2$s am %3$s.',
            'No payment received yet. Make a real test payment of 1 USD and watch it arrive in your wallet.' => 'Noch keine Zahlung erhalten. Mache eine echte Testzahlung über 1 USD und sieh zu, wie sie in deiner Wallet ankommt.',
            'Status' => 'Status',
            'Make a 1 USD test payment' => 'Testzahlung über 1 USD machen',
            'Your site is connected to Blokbay: the keys and the payment notifications are set up.' => 'Deine Website ist mit Blokbay verbunden: Schlüssel und Zahlungsbenachrichtigungen sind eingerichtet.',
            'Crypto payments are active and go straight to your wallet. We created your Blokbay account: check your inbox to open your dashboard.' => 'Krypto-Zahlungen sind aktiv und gehen direkt an deine Wallet. Wir haben dein Blokbay-Konto erstellt: Sieh in dein Postfach, um dein Dashboard zu öffnen.',
            'The connection was cancelled. Nothing was changed.' => 'Die Verbindung wurde abgebrochen. Es wurde nichts geändert.',
            'The connection could not be verified (it expired or was started in another browser). Click the button again.' => 'Die Verbindung konnte nicht bestätigt werden (sie ist abgelaufen oder wurde in einem anderen Browser gestartet). Klicke erneut auf die Schaltfläche.',
            'Blokbay could not complete the connection. Try again in a minute, or paste your API keys in the advanced settings.' => 'Blokbay konnte die Verbindung nicht abschließen. Versuche es in einer Minute erneut oder füge deine API-Schlüssel in den erweiterten Einstellungen ein.',
            'This email already has a Blokbay account. Use "Connect with Blokbay" to connect this site to it.' => 'Diese E-Mail-Adresse hat bereits ein Blokbay-Konto. Nutze „Connect with Blokbay“, um diese Website damit zu verbinden.',
            'Too many activations from here right now. Use "Connect with Blokbay" instead, or try again later.' => 'Gerade zu viele Aktivierungen von hier. Nutze stattdessen „Connect with Blokbay“ oder versuche es später erneut.',
            'The wallet address is not valid: paste an EVM address (0x followed by 40 characters).' => 'Die Wallet-Adresse ist ungültig: Füge eine EVM-Adresse ein (0x gefolgt von 40 Zeichen).',
            'Enter a valid email address.' => 'Gib eine gültige E-Mail-Adresse ein.',
            'One-click activation needs a public https address for this site. Paste your API keys in the advanced settings instead.' => 'Die Aktivierung mit einem Klick braucht eine öffentliche https-Adresse für diese Website. Füge stattdessen deine API-Schlüssel in den erweiterten Einstellungen ein.',
            'Connect with Blokbay' => 'Connect with Blokbay',
            'Connected to Blokbay' => 'Mit Blokbay verbunden',
            'Blokbay account: %s' => 'Blokbay-Konto: %s',
            'Open the Blokbay dashboard' => 'Blokbay-Dashboard öffnen',
            'Connect with Blokbay in one click' => 'Mit einem Klick mit Blokbay verbinden',
            'Sign in to Blokbay (or create your account), confirm the wallet where you want to be paid and come back here: the keys and the payment notifications are set up for you. Nothing to copy.' => 'Melde dich bei Blokbay an (oder erstelle dein Konto), bestätige die Wallet, an die du bezahlt werden möchtest, und komm hierher zurück: Schlüssel und Zahlungsbenachrichtigungen werden für dich eingerichtet. Nichts zu kopieren.',
            'Or start with just a wallet' => 'Oder starte nur mit einer Wallet',
            'Enter the wallet address where you want to be paid and your email. Payments work right away and go straight to that wallet; we create your Blokbay account and email you the link to your dashboard.' => 'Gib die Wallet-Adresse, an die du bezahlt werden möchtest, und deine E-Mail-Adresse ein. Zahlungen funktionieren sofort und gehen direkt an diese Wallet; wir erstellen dein Blokbay-Konto und senden dir den Link zu deinem Dashboard per E-Mail.',
            'Wallet address (EVM: Ethereum, Polygon, BNB Chain, Base, Arbitrum)' => 'Wallet-Adresse (EVM: Ethereum, Polygon, BNB Chain, Base, Arbitrum)',
            'Email' => 'E-Mail',
            'Activate' => 'Aktivieren',
            'Only the public address: Blokbay never asks for private keys or recovery phrases. Already have a Blokbay account? Use "Connect with Blokbay".' => 'Nur die öffentliche Adresse: Blokbay fragt nie nach privaten Schlüsseln oder Wiederherstellungsphrasen. Du hast schon ein Blokbay-Konto? Nutze „Connect with Blokbay“.',
            'No wallet yet? Create one in 2 minutes.' => 'Noch keine Wallet? Erstelle eine in 2 Minuten.',
            'Do not use the deposit address of an exchange: use a wallet whose keys you hold.' => 'Verwende nicht die Einzahlungsadresse einer Börse: Nutze eine Wallet, deren Schlüssel du selbst hältst.',
            'Which wallet to choose' => 'Welche Wallet wählen',
            'Advanced settings: API keys (for developers)' => 'Erweiterte Einstellungen: API-Schlüssel (für Entwickler)',
            'These fields are filled in automatically when you connect. Paste keys by hand only if you manage them yourself.' => 'Diese Felder werden beim Verbinden automatisch ausgefüllt. Füge Schlüssel nur von Hand ein, wenn du sie selbst verwaltest.',
            'Check connection' => 'Verbindung prüfen',
            'The plugin contacts blokbay.com only when you press a button: this one checks the saved keys and shows the status.' => 'Das Plugin kontaktiert blokbay.com nur, wenn du eine Schaltfläche drückst: Diese prüft die gespeicherten Schlüssel und zeigt den Status.',
            'Blokbay could not be reached, so the status cannot be shown. Try again in a minute.' => 'Blokbay war nicht erreichbar, daher kann der Status nicht angezeigt werden. Versuche es in einer Minute erneut.',
        ],
        'es_ES' => [
            'Sorry, you are not allowed to do that.' => 'Lo siento, no tienes permiso para hacer eso.',
            'OK:' => 'Correcto:',
            'To do:' => 'Pendiente:',
            'Blokbay does not accept the saved secret key (it was replaced or mistyped): payments cannot be created.' => 'Blokbay no acepta la clave secreta guardada (se reemplazó o está mal escrita): no se pueden crear pagos.',
            'Connect again' => 'Conectar de nuevo',
            'Connected: the API keys are valid.' => 'Conectado: las claves API son válidas.',
            'Wallet set: your customers can pay with %s.' => 'Wallet configurada: tus clientes pueden pagar con %s.',
            'No wallet address yet: customers cannot pay until you add the address where you want to be paid.' => 'Aún no hay dirección de wallet: los clientes no pueden pagar hasta que añadas la dirección donde quieres cobrar.',
            'Add your wallet' => 'Añadir tu wallet',
            'Payment notifications are not set up: Blokbay does not know the address of this site, so payments are confirmed only when the customer comes back.' => 'Los avisos de pago no están configurados: Blokbay no conoce la dirección de este sitio, así que los pagos solo se confirman cuando el cliente vuelve.',
            'Payment notifications go to another site (%s), not to this site.' => 'Los avisos de pago van a otro sitio (%s), no a este.',
            'Payment notifications work: last event received on %s.' => 'Los avisos de pago funcionan: último evento recibido el %s.',
            'No payment notification has reached this site yet. Send a test event from your Blokbay dashboard and reload this page.' => 'Todavía no ha llegado ningún aviso de pago a este sitio. Envía un evento de prueba desde tu panel de Blokbay y recarga esta página.',
            'Send a test event' => 'Enviar un evento de prueba',
            'Last payment received: %1$s %2$s on %3$s.' => 'Último pago recibido: %1$s %2$s el %3$s.',
            'No payment received yet. Make a real test payment of 1 USD and watch it arrive in your wallet.' => 'Aún no se ha recibido ningún pago. Haz un pago de prueba real de 1 USD y míralo llegar a tu wallet.',
            'Status' => 'Estado',
            'Make a 1 USD test payment' => 'Hacer un pago de prueba de 1 USD',
            'Your site is connected to Blokbay: the keys and the payment notifications are set up.' => 'Tu sitio está conectado a Blokbay: las claves y los avisos de pago están configurados.',
            'Crypto payments are active and go straight to your wallet. We created your Blokbay account: check your inbox to open your dashboard.' => 'Los pagos en crypto están activos y llegan directamente a tu wallet. Hemos creado tu cuenta de Blokbay: revisa tu correo para abrir tu panel.',
            'The connection was cancelled. Nothing was changed.' => 'La conexión se canceló. No se cambió nada.',
            'The connection could not be verified (it expired or was started in another browser). Click the button again.' => 'No se pudo verificar la conexión (caducó o se inició en otro navegador). Pulsa el botón de nuevo.',
            'Blokbay could not complete the connection. Try again in a minute, or paste your API keys in the advanced settings.' => 'Blokbay no pudo completar la conexión. Inténtalo de nuevo en un minuto o pega tus claves API en los ajustes avanzados.',
            'This email already has a Blokbay account. Use "Connect with Blokbay" to connect this site to it.' => 'Este email ya tiene una cuenta de Blokbay. Usa «Connect with Blokbay» para conectar este sitio a ella.',
            'Too many activations from here right now. Use "Connect with Blokbay" instead, or try again later.' => 'Demasiadas activaciones desde aquí en este momento. Usa «Connect with Blokbay» o inténtalo más tarde.',
            'The wallet address is not valid: paste an EVM address (0x followed by 40 characters).' => 'La dirección de la wallet no es válida: pega una dirección EVM (0x seguido de 40 caracteres).',
            'Enter a valid email address.' => 'Introduce una dirección de email válida.',
            'One-click activation needs a public https address for this site. Paste your API keys in the advanced settings instead.' => 'La activación con un clic necesita una dirección https pública para este sitio. Pega tus claves API en los ajustes avanzados.',
            'Connect with Blokbay' => 'Connect with Blokbay',
            'Connected to Blokbay' => 'Conectado a Blokbay',
            'Blokbay account: %s' => 'Cuenta de Blokbay: %s',
            'Open the Blokbay dashboard' => 'Abrir el panel de Blokbay',
            'Connect with Blokbay in one click' => 'Conecta con Blokbay con un clic',
            'Sign in to Blokbay (or create your account), confirm the wallet where you want to be paid and come back here: the keys and the payment notifications are set up for you. Nothing to copy.' => 'Inicia sesión en Blokbay (o crea tu cuenta), confirma la wallet donde quieres cobrar y vuelve aquí: las claves y los avisos de pago se configuran solos. Nada que copiar.',
            'Or start with just a wallet' => 'O empieza solo con una wallet',
            'Enter the wallet address where you want to be paid and your email. Payments work right away and go straight to that wallet; we create your Blokbay account and email you the link to your dashboard.' => 'Escribe la dirección de la wallet donde quieres cobrar y tu email. Los pagos funcionan enseguida y llegan directamente a esa wallet; creamos tu cuenta de Blokbay y te enviamos por email el enlace a tu panel.',
            'Wallet address (EVM: Ethereum, Polygon, BNB Chain, Base, Arbitrum)' => 'Dirección de la wallet (EVM: Ethereum, Polygon, BNB Chain, Base, Arbitrum)',
            'Email' => 'Email',
            'Activate' => 'Activar',
            'Only the public address: Blokbay never asks for private keys or recovery phrases. Already have a Blokbay account? Use "Connect with Blokbay".' => 'Solo la dirección pública: Blokbay nunca pide claves privadas ni frases de recuperación. ¿Ya tienes una cuenta de Blokbay? Usa «Connect with Blokbay».',
            'No wallet yet? Create one in 2 minutes.' => '¿Aún no tienes wallet? Créala en 2 minutos.',
            'Do not use the deposit address of an exchange: use a wallet whose keys you hold.' => 'No uses la dirección de depósito de un exchange: usa una wallet cuyas claves tengas tú.',
            'Which wallet to choose' => 'Qué wallet elegir',
            'Advanced settings: API keys (for developers)' => 'Ajustes avanzados: claves API (para desarrolladores)',
            'These fields are filled in automatically when you connect. Paste keys by hand only if you manage them yourself.' => 'Estos campos se rellenan solos al conectar. Pega las claves a mano solo si las gestionas tú.',
            'Check connection' => 'Comprobar conexión',
            'The plugin contacts blokbay.com only when you press a button: this one checks the saved keys and shows the status.' => 'El plugin contacta con blokbay.com solo cuando pulsas un botón: este comprueba las claves guardadas y muestra el estado.',
            'Blokbay could not be reached, so the status cannot be shown. Try again in a minute.' => 'No se ha podido contactar con Blokbay, así que no se puede mostrar el estado. Inténtalo de nuevo en un minuto.',
        ],
        'pt_BR' => [
            'Sorry, you are not allowed to do that.' => 'Desculpe, você não tem permissão para fazer isso.',
            'OK:' => 'OK:',
            'To do:' => 'A fazer:',
            'Blokbay does not accept the saved secret key (it was replaced or mistyped): payments cannot be created.' => 'O Blokbay não aceita a chave secreta salva (ela foi substituída ou digitada errado): não é possível criar pagamentos.',
            'Connect again' => 'Conectar de novo',
            'Connected: the API keys are valid.' => 'Conectado: as chaves API são válidas.',
            'Wallet set: your customers can pay with %s.' => 'Wallet configurada: seus clientes podem pagar com %s.',
            'No wallet address yet: customers cannot pay until you add the address where you want to be paid.' => 'Ainda não há endereço de wallet: os clientes não podem pagar até você adicionar o endereço onde quer receber.',
            'Add your wallet' => 'Adicionar sua wallet',
            'Payment notifications are not set up: Blokbay does not know the address of this site, so payments are confirmed only when the customer comes back.' => 'Os avisos de pagamento não estão configurados: o Blokbay não conhece o endereço deste site, então os pagamentos só são confirmados quando o cliente volta.',
            'Payment notifications go to another site (%s), not to this site.' => 'Os avisos de pagamento vão para outro site (%s), não para este.',
            'Payment notifications work: last event received on %s.' => 'Os avisos de pagamento funcionam: último evento recebido em %s.',
            'No payment notification has reached this site yet. Send a test event from your Blokbay dashboard and reload this page.' => 'Nenhum aviso de pagamento chegou a este site ainda. Envie um evento de teste pelo seu painel Blokbay e recarregue esta página.',
            'Send a test event' => 'Enviar um evento de teste',
            'Last payment received: %1$s %2$s on %3$s.' => 'Último pagamento recebido: %1$s %2$s em %3$s.',
            'No payment received yet. Make a real test payment of 1 USD and watch it arrive in your wallet.' => 'Nenhum pagamento recebido ainda. Faça um pagamento de teste real de 1 USD e veja-o chegar à sua wallet.',
            'Status' => 'Status',
            'Make a 1 USD test payment' => 'Fazer um pagamento de teste de 1 USD',
            'Your site is connected to Blokbay: the keys and the payment notifications are set up.' => 'Seu site está conectado ao Blokbay: as chaves e os avisos de pagamento estão configurados.',
            'Crypto payments are active and go straight to your wallet. We created your Blokbay account: check your inbox to open your dashboard.' => 'Os pagamentos em crypto estão ativos e vão direto para a sua wallet. Criamos sua conta Blokbay: confira seu email para abrir seu painel.',
            'The connection was cancelled. Nothing was changed.' => 'A conexão foi cancelada. Nada foi alterado.',
            'The connection could not be verified (it expired or was started in another browser). Click the button again.' => 'Não foi possível verificar a conexão (ela expirou ou foi iniciada em outro navegador). Clique no botão de novo.',
            'Blokbay could not complete the connection. Try again in a minute, or paste your API keys in the advanced settings.' => 'O Blokbay não conseguiu concluir a conexão. Tente de novo em um minuto ou cole suas chaves API nas configurações avançadas.',
            'This email already has a Blokbay account. Use "Connect with Blokbay" to connect this site to it.' => 'Este email já tem uma conta Blokbay. Use "Connect with Blokbay" para conectar este site a ela.',
            'Too many activations from here right now. Use "Connect with Blokbay" instead, or try again later.' => 'Muitas ativações a partir daqui neste momento. Use "Connect with Blokbay" ou tente mais tarde.',
            'The wallet address is not valid: paste an EVM address (0x followed by 40 characters).' => 'O endereço da wallet não é válido: cole um endereço EVM (0x seguido de 40 caracteres).',
            'Enter a valid email address.' => 'Digite um endereço de email válido.',
            'One-click activation needs a public https address for this site. Paste your API keys in the advanced settings instead.' => 'A ativação com um clique precisa de um endereço https público para este site. Cole suas chaves API nas configurações avançadas.',
            'Connect with Blokbay' => 'Connect with Blokbay',
            'Connected to Blokbay' => 'Conectado ao Blokbay',
            'Blokbay account: %s' => 'Conta Blokbay: %s',
            'Open the Blokbay dashboard' => 'Abrir o painel Blokbay',
            'Connect with Blokbay in one click' => 'Conecte ao Blokbay com um clique',
            'Sign in to Blokbay (or create your account), confirm the wallet where you want to be paid and come back here: the keys and the payment notifications are set up for you. Nothing to copy.' => 'Entre no Blokbay (ou crie sua conta), confirme a wallet onde quer receber e volte para cá: as chaves e os avisos de pagamento são configurados para você. Nada para copiar.',
            'Or start with just a wallet' => 'Ou comece só com uma wallet',
            'Enter the wallet address where you want to be paid and your email. Payments work right away and go straight to that wallet; we create your Blokbay account and email you the link to your dashboard.' => 'Digite o endereço da wallet onde quer receber e seu email. Os pagamentos funcionam na hora e vão direto para essa wallet; criamos sua conta Blokbay e enviamos por email o link do seu painel.',
            'Wallet address (EVM: Ethereum, Polygon, BNB Chain, Base, Arbitrum)' => 'Endereço da wallet (EVM: Ethereum, Polygon, BNB Chain, Base, Arbitrum)',
            'Email' => 'Email',
            'Activate' => 'Ativar',
            'Only the public address: Blokbay never asks for private keys or recovery phrases. Already have a Blokbay account? Use "Connect with Blokbay".' => 'Apenas o endereço público: o Blokbay nunca pede chaves privadas nem frases de recuperação. Já tem uma conta Blokbay? Use "Connect with Blokbay".',
            'No wallet yet? Create one in 2 minutes.' => 'Ainda não tem wallet? Crie uma em 2 minutos.',
            'Do not use the deposit address of an exchange: use a wallet whose keys you hold.' => 'Não use o endereço de depósito de uma exchange: use uma wallet cujas chaves são suas.',
            'Which wallet to choose' => 'Qual wallet escolher',
            'Advanced settings: API keys (for developers)' => 'Configurações avançadas: chaves API (para desenvolvedores)',
            'These fields are filled in automatically when you connect. Paste keys by hand only if you manage them yourself.' => 'Estes campos são preenchidos automaticamente ao conectar. Cole as chaves à mão apenas se você mesmo as gerencia.',
            'Check connection' => 'Verificar conexão',
            'The plugin contacts blokbay.com only when you press a button: this one checks the saved keys and shows the status.' => 'O plugin contata blokbay.com somente quando você pressiona um botão: este verifica as chaves salvas e mostra o status.',
            'Blokbay could not be reached, so the status cannot be shown. Try again in a minute.' => 'Não foi possível contatar a Blokbay, então o status não pode ser mostrado. Tente novamente em um minuto.',
        ],
        'ru_RU' => [
            'Sorry, you are not allowed to do that.' => 'Извини, у тебя нет прав для этого действия.',
            'OK:' => 'ОК:',
            'To do:' => 'Нужно сделать:',
            'Blokbay does not accept the saved secret key (it was replaced or mistyped): payments cannot be created.' => 'Blokbay не принимает сохранённый секретный ключ (он был заменён или введён с ошибкой): платежи создать нельзя.',
            'Connect again' => 'Подключить заново',
            'Connected: the API keys are valid.' => 'Подключено: API-ключи действительны.',
            'Wallet set: your customers can pay with %s.' => 'Кошелёк указан: твои клиенты могут платить в %s.',
            'No wallet address yet: customers cannot pay until you add the address where you want to be paid.' => 'Адрес кошелька ещё не указан: клиенты не смогут платить, пока ты не добавишь адрес для получения оплаты.',
            'Add your wallet' => 'Добавить кошелёк',
            'Payment notifications are not set up: Blokbay does not know the address of this site, so payments are confirmed only when the customer comes back.' => 'Уведомления о платежах не настроены: Blokbay не знает адрес этого сайта, поэтому платежи подтверждаются только когда клиент возвращается.',
            'Payment notifications go to another site (%s), not to this site.' => 'Уведомления о платежах уходят на другой сайт (%s), а не на этот.',
            'Payment notifications work: last event received on %s.' => 'Уведомления о платежах работают: последнее событие получено %s.',
            'No payment notification has reached this site yet. Send a test event from your Blokbay dashboard and reload this page.' => 'На этот сайт ещё не пришло ни одного уведомления о платеже. Отправь тестовое событие из панели Blokbay и обнови страницу.',
            'Send a test event' => 'Отправить тестовое событие',
            'Last payment received: %1$s %2$s on %3$s.' => 'Последний полученный платёж: %1$s %2$s, %3$s.',
            'No payment received yet. Make a real test payment of 1 USD and watch it arrive in your wallet.' => 'Платежей пока нет. Сделай настоящий тестовый платёж на 1 USD и посмотри, как он придёт на твой кошелёк.',
            'Status' => 'Статус',
            'Make a 1 USD test payment' => 'Сделать тестовый платёж на 1 USD',
            'Your site is connected to Blokbay: the keys and the payment notifications are set up.' => 'Твой сайт подключён к Blokbay: ключи и уведомления о платежах настроены.',
            'Crypto payments are active and go straight to your wallet. We created your Blokbay account: check your inbox to open your dashboard.' => 'Криптоплатежи включены и идут напрямую на твой кошелёк. Мы создали твой аккаунт Blokbay: проверь почту, чтобы открыть панель.',
            'The connection was cancelled. Nothing was changed.' => 'Подключение отменено. Ничего не изменилось.',
            'The connection could not be verified (it expired or was started in another browser). Click the button again.' => 'Не удалось проверить подключение (оно истекло или было начато в другом браузере). Нажми кнопку ещё раз.',
            'Blokbay could not complete the connection. Try again in a minute, or paste your API keys in the advanced settings.' => 'Blokbay не смог завершить подключение. Попробуй через минуту или вставь API-ключи в расширенных настройках.',
            'This email already has a Blokbay account. Use "Connect with Blokbay" to connect this site to it.' => 'У этого email уже есть аккаунт Blokbay. Используй «Connect with Blokbay», чтобы подключить к нему этот сайт.',
            'Too many activations from here right now. Use "Connect with Blokbay" instead, or try again later.' => 'Сейчас отсюда слишком много активаций. Используй «Connect with Blokbay» или попробуй позже.',
            'The wallet address is not valid: paste an EVM address (0x followed by 40 characters).' => 'Адрес кошелька недействителен: вставь EVM-адрес (0x и 40 символов).',
            'Enter a valid email address.' => 'Введи действительный адрес электронной почты.',
            'One-click activation needs a public https address for this site. Paste your API keys in the advanced settings instead.' => 'Для активации в один клик нужен публичный https-адрес этого сайта. Вставь API-ключи в расширенных настройках.',
            'Connect with Blokbay' => 'Connect with Blokbay',
            'Connected to Blokbay' => 'Подключено к Blokbay',
            'Blokbay account: %s' => 'Аккаунт Blokbay: %s',
            'Open the Blokbay dashboard' => 'Открыть панель Blokbay',
            'Connect with Blokbay in one click' => 'Подключись к Blokbay в один клик',
            'Sign in to Blokbay (or create your account), confirm the wallet where you want to be paid and come back here: the keys and the payment notifications are set up for you. Nothing to copy.' => 'Войди в Blokbay (или создай аккаунт), подтверди кошелёк для получения оплаты и вернись сюда: ключи и уведомления о платежах настроятся сами. Ничего копировать не нужно.',
            'Or start with just a wallet' => 'Или начни только с кошелька',
            'Enter the wallet address where you want to be paid and your email. Payments work right away and go straight to that wallet; we create your Blokbay account and email you the link to your dashboard.' => 'Укажи адрес кошелька для получения оплаты и свой email. Платежи работают сразу и идут напрямую на этот кошелёк; мы создадим твой аккаунт Blokbay и пришлём на почту ссылку на панель.',
            'Wallet address (EVM: Ethereum, Polygon, BNB Chain, Base, Arbitrum)' => 'Адрес кошелька (EVM: Ethereum, Polygon, BNB Chain, Base, Arbitrum)',
            'Email' => 'Email',
            'Activate' => 'Активировать',
            'Only the public address: Blokbay never asks for private keys or recovery phrases. Already have a Blokbay account? Use "Connect with Blokbay".' => 'Только публичный адрес: Blokbay никогда не спрашивает приватные ключи или фразы восстановления. Уже есть аккаунт Blokbay? Используй «Connect with Blokbay».',
            'No wallet yet? Create one in 2 minutes.' => 'Ещё нет кошелька? Создай его за 2 минуты.',
            'Do not use the deposit address of an exchange: use a wallet whose keys you hold.' => 'Не используй депозитный адрес биржи: нужен кошелёк, ключи от которого хранятся у тебя.',
            'Which wallet to choose' => 'Какой кошелёк выбрать',
            'Advanced settings: API keys (for developers)' => 'Расширенные настройки: API-ключи (для разработчиков)',
            'These fields are filled in automatically when you connect. Paste keys by hand only if you manage them yourself.' => 'Эти поля заполняются автоматически при подключении. Вставляй ключи вручную, только если управляешь ими сам.',
            'Check connection' => 'Проверить подключение',
            'The plugin contacts blokbay.com only when you press a button: this one checks the saved keys and shows the status.' => 'Плагин обращается к blokbay.com только когда вы нажимаете кнопку: эта кнопка проверяет сохранённые ключи и показывает статус.',
            'Blokbay could not be reached, so the status cannot be shown. Try again in a minute.' => 'Не удалось связаться с Blokbay, поэтому статус нельзя показать. Попробуйте ещё раз через минуту.',
        ],
        'zh_CN' => [
            'Sorry, you are not allowed to do that.' => '抱歉，你无权执行此操作。',
            'OK:' => '正常：',
            'To do:' => '待办：',
            'Blokbay does not accept the saved secret key (it was replaced or mistyped): payments cannot be created.' => 'Blokbay 不接受已保存的私密密钥（已被替换或输入有误）：无法创建付款。',
            'Connect again' => '重新连接',
            'Connected: the API keys are valid.' => '已连接：API 密钥有效。',
            'Wallet set: your customers can pay with %s.' => '钱包已设置：你的客户可以使用 %s 付款。',
            'No wallet address yet: customers cannot pay until you add the address where you want to be paid.' => '尚未设置钱包地址：在你添加收款地址之前，客户无法付款。',
            'Add your wallet' => '添加你的钱包',
            'Payment notifications are not set up: Blokbay does not know the address of this site, so payments are confirmed only when the customer comes back.' => '付款通知尚未设置：Blokbay 不知道此网站的地址，因此只有客户返回时才会确认付款。',
            'Payment notifications go to another site (%s), not to this site.' => '付款通知发送到了另一个网站（%s），而不是本网站。',
            'Payment notifications work: last event received on %s.' => '付款通知正常：最近一次事件接收于 %s。',
            'No payment notification has reached this site yet. Send a test event from your Blokbay dashboard and reload this page.' => '此网站尚未收到任何付款通知。请从 Blokbay 控制面板发送测试事件，然后刷新此页面。',
            'Send a test event' => '发送测试事件',
            'Last payment received: %1$s %2$s on %3$s.' => '最近收到的付款：%1$s %2$s，%3$s。',
            'No payment received yet. Make a real test payment of 1 USD and watch it arrive in your wallet.' => '尚未收到付款。请做一笔 1 USD 的真实测试付款，看着它到达你的钱包。',
            'Status' => '状态',
            'Make a 1 USD test payment' => '做一笔 1 USD 的测试付款',
            'Your site is connected to Blokbay: the keys and the payment notifications are set up.' => '你的网站已连接到 Blokbay：密钥和付款通知已设置。',
            'Crypto payments are active and go straight to your wallet. We created your Blokbay account: check your inbox to open your dashboard.' => '加密货币付款已启用，并直接进入你的钱包。我们已为你创建 Blokbay 账户：请查看邮箱以打开控制面板。',
            'The connection was cancelled. Nothing was changed.' => '连接已取消。未做任何更改。',
            'The connection could not be verified (it expired or was started in another browser). Click the button again.' => '无法验证此连接（已过期或在其他浏览器中发起）。请再次点击按钮。',
            'Blokbay could not complete the connection. Try again in a minute, or paste your API keys in the advanced settings.' => 'Blokbay 无法完成连接。请一分钟后重试，或在高级设置中粘贴你的 API 密钥。',
            'This email already has a Blokbay account. Use "Connect with Blokbay" to connect this site to it.' => '此邮箱已有 Blokbay 账户。请使用“Connect with Blokbay”将此网站连接到该账户。',
            'Too many activations from here right now. Use "Connect with Blokbay" instead, or try again later.' => '此处的激活次数暂时过多。请改用“Connect with Blokbay”，或稍后再试。',
            'The wallet address is not valid: paste an EVM address (0x followed by 40 characters).' => '钱包地址无效：请粘贴 EVM 地址（0x 加 40 个字符）。',
            'Enter a valid email address.' => '请输入有效的邮箱地址。',
            'One-click activation needs a public https address for this site. Paste your API keys in the advanced settings instead.' => '一键激活需要此网站有公开的 https 地址。请改为在高级设置中粘贴你的 API 密钥。',
            'Connect with Blokbay' => 'Connect with Blokbay',
            'Connected to Blokbay' => '已连接到 Blokbay',
            'Blokbay account: %s' => 'Blokbay 账户：%s',
            'Open the Blokbay dashboard' => '打开 Blokbay 控制面板',
            'Connect with Blokbay in one click' => '一键连接 Blokbay',
            'Sign in to Blokbay (or create your account), confirm the wallet where you want to be paid and come back here: the keys and the payment notifications are set up for you. Nothing to copy.' => '登录 Blokbay（或创建账户），确认你的收款钱包，然后回到这里：密钥和付款通知会自动设置。无需复制任何内容。',
            'Or start with just a wallet' => '或者只用一个钱包开始',
            'Enter the wallet address where you want to be paid and your email. Payments work right away and go straight to that wallet; we create your Blokbay account and email you the link to your dashboard.' => '输入你的收款钱包地址和邮箱。付款立即可用并直接进入该钱包；我们会为你创建 Blokbay 账户，并通过邮件发送控制面板链接。',
            'Wallet address (EVM: Ethereum, Polygon, BNB Chain, Base, Arbitrum)' => '钱包地址（EVM：Ethereum、Polygon、BNB Chain、Base、Arbitrum）',
            'Email' => '邮箱',
            'Activate' => '激活',
            'Only the public address: Blokbay never asks for private keys or recovery phrases. Already have a Blokbay account? Use "Connect with Blokbay".' => '只需公开地址：Blokbay 绝不会索要私钥或助记词。已有 Blokbay 账户？请使用“Connect with Blokbay”。',
            'No wallet yet? Create one in 2 minutes.' => '还没有钱包？2 分钟即可创建。',
            'Do not use the deposit address of an exchange: use a wallet whose keys you hold.' => '不要使用交易所的充值地址：请使用由你自己掌握密钥的钱包。',
            'Which wallet to choose' => '如何选择钱包',
            'Advanced settings: API keys (for developers)' => '高级设置：API 密钥（面向开发者）',
            'These fields are filled in automatically when you connect. Paste keys by hand only if you manage them yourself.' => '连接时这些字段会自动填写。只有在你自行管理密钥时才需要手动粘贴。',
            'Check connection' => '检查连接',
            'The plugin contacts blokbay.com only when you press a button: this one checks the saved keys and shows the status.' => '插件仅在您按下按钮时才会联系 blokbay.com：此按钮会检查已保存的密钥并显示状态。',
            'Blokbay could not be reached, so the status cannot be shown. Try again in a minute.' => '无法连接 Blokbay，因此无法显示状态。请一分钟后重试。',
        ],
        'ja' => [
            'Sorry, you are not allowed to do that.' => '申し訳ありませんが、この操作を行う権限がありません。',
            'OK:' => 'OK：',
            'To do:' => '要対応：',
            'Blokbay does not accept the saved secret key (it was replaced or mistyped): payments cannot be created.' => '保存されているシークレットキーを Blokbay が受け付けません（置き換えられたか、入力に誤りがあります）。支払いを作成できません。',
            'Connect again' => '再接続',
            'Connected: the API keys are valid.' => '接続済み：API キーは有効です。',
            'Wallet set: your customers can pay with %s.' => 'ウォレット設定済み：お客様は %s で支払えます。',
            'No wallet address yet: customers cannot pay until you add the address where you want to be paid.' => 'ウォレットアドレスが未設定です。受取先アドレスを追加するまで、お客様は支払えません。',
            'Add your wallet' => 'ウォレットを追加',
            'Payment notifications are not set up: Blokbay does not know the address of this site, so payments are confirmed only when the customer comes back.' => '支払い通知が設定されていません。Blokbay がこのサイトのアドレスを把握していないため、支払いはお客様が戻ったときにのみ確認されます。',
            'Payment notifications go to another site (%s), not to this site.' => '支払い通知はこのサイトではなく、別のサイト（%s）に送られています。',
            'Payment notifications work: last event received on %s.' => '支払い通知は正常です：最後のイベント受信日時 %s。',
            'No payment notification has reached this site yet. Send a test event from your Blokbay dashboard and reload this page.' => 'このサイトにはまだ支払い通知が届いていません。Blokbay ダッシュボードからテストイベントを送信し、このページを再読み込みしてください。',
            'Send a test event' => 'テストイベントを送信',
            'Last payment received: %1$s %2$s on %3$s.' => '最後に受け取った支払い：%1$s %2$s（%3$s）。',
            'No payment received yet. Make a real test payment of 1 USD and watch it arrive in your wallet.' => 'まだ支払いを受け取っていません。1 USD の実際のテスト支払いを行い、ウォレットに届くのを確認してください。',
            'Status' => 'ステータス',
            'Make a 1 USD test payment' => '1 USD のテスト支払いを行う',
            'Your site is connected to Blokbay: the keys and the payment notifications are set up.' => 'サイトが Blokbay に接続されました。キーと支払い通知は設定済みです。',
            'Crypto payments are active and go straight to your wallet. We created your Blokbay account: check your inbox to open your dashboard.' => '暗号資産の支払いが有効になり、ウォレットに直接届きます。Blokbay アカウントを作成しました。受信トレイを確認してダッシュボードを開いてください。',
            'The connection was cancelled. Nothing was changed.' => '接続はキャンセルされました。変更はありません。',
            'The connection could not be verified (it expired or was started in another browser). Click the button again.' => '接続を確認できませんでした（期限切れか、別のブラウザで開始されました）。もう一度ボタンを押してください。',
            'Blokbay could not complete the connection. Try again in a minute, or paste your API keys in the advanced settings.' => 'Blokbay が接続を完了できませんでした。1 分後にもう一度試すか、詳細設定に API キーを貼り付けてください。',
            'This email already has a Blokbay account. Use "Connect with Blokbay" to connect this site to it.' => 'このメールアドレスにはすでに Blokbay アカウントがあります。「Connect with Blokbay」でこのサイトを接続してください。',
            'Too many activations from here right now. Use "Connect with Blokbay" instead, or try again later.' => '現在、ここからの有効化が多すぎます。「Connect with Blokbay」を使うか、後でもう一度お試しください。',
            'The wallet address is not valid: paste an EVM address (0x followed by 40 characters).' => 'ウォレットアドレスが無効です。EVM アドレス（0x に続く 40 文字）を貼り付けてください。',
            'Enter a valid email address.' => '有効なメールアドレスを入力してください。',
            'One-click activation needs a public https address for this site. Paste your API keys in the advanced settings instead.' => 'ワンクリック有効化には、このサイトの公開 https アドレスが必要です。代わりに詳細設定に API キーを貼り付けてください。',
            'Connect with Blokbay' => 'Connect with Blokbay',
            'Connected to Blokbay' => 'Blokbay に接続済み',
            'Blokbay account: %s' => 'Blokbay アカウント：%s',
            'Open the Blokbay dashboard' => 'Blokbay ダッシュボードを開く',
            'Connect with Blokbay in one click' => 'ワンクリックで Blokbay に接続',
            'Sign in to Blokbay (or create your account), confirm the wallet where you want to be paid and come back here: the keys and the payment notifications are set up for you. Nothing to copy.' => 'Blokbay にログイン（またはアカウントを作成）し、受取先のウォレットを確認してここに戻ります。キーと支払い通知は自動で設定されます。コピーは不要です。',
            'Or start with just a wallet' => 'またはウォレットだけで始める',
            'Enter the wallet address where you want to be paid and your email. Payments work right away and go straight to that wallet; we create your Blokbay account and email you the link to your dashboard.' => '受取先のウォレットアドレスとメールアドレスを入力してください。支払いはすぐに利用でき、そのウォレットに直接届きます。Blokbay アカウントを作成し、ダッシュボードへのリンクをメールでお送りします。',
            'Wallet address (EVM: Ethereum, Polygon, BNB Chain, Base, Arbitrum)' => 'ウォレットアドレス（EVM：Ethereum、Polygon、BNB Chain、Base、Arbitrum）',
            'Email' => 'メールアドレス',
            'Activate' => '有効化',
            'Only the public address: Blokbay never asks for private keys or recovery phrases. Already have a Blokbay account? Use "Connect with Blokbay".' => '公開アドレスのみ：Blokbay が秘密鍵やリカバリーフレーズを尋ねることはありません。すでに Blokbay アカウントをお持ちですか？「Connect with Blokbay」を使ってください。',
            'No wallet yet? Create one in 2 minutes.' => 'ウォレットをお持ちでないですか？2 分で作成できます。',
            'Do not use the deposit address of an exchange: use a wallet whose keys you hold.' => '取引所の入金アドレスは使わず、自分で鍵を管理するウォレットを使ってください。',
            'Which wallet to choose' => 'ウォレットの選び方',
            'Advanced settings: API keys (for developers)' => '詳細設定：API キー（開発者向け）',
            'These fields are filled in automatically when you connect. Paste keys by hand only if you manage them yourself.' => 'これらの項目は接続時に自動で入力されます。キーを自分で管理する場合のみ、手動で貼り付けてください。',
            'Check connection' => '接続を確認',
            'The plugin contacts blokbay.com only when you press a button: this one checks the saved keys and shows the status.' => 'プラグインが blokbay.com に接続するのはボタンを押したときだけです。このボタンは保存済みのキーを確認し、状態を表示します。',
            'Blokbay could not be reached, so the status cannot be shown. Try again in a minute.' => 'Blokbay に接続できなかったため、状態を表示できません。1 分後にもう一度お試しください。',
        ],
        'hi_IN' => [
            'Sorry, you are not allowed to do that.' => 'क्षमा करें, आपको यह करने की अनुमति नहीं है।',
            'OK:' => 'ठीक:',
            'To do:' => 'करना बाकी:',
            'Blokbay does not accept the saved secret key (it was replaced or mistyped): payments cannot be created.' => 'Blokbay सहेजी गई गुप्त कुंजी स्वीकार नहीं करता (वह बदल दी गई है या गलत लिखी गई है): भुगतान नहीं बनाए जा सकते।',
            'Connect again' => 'फिर से जोड़ें',
            'Connected: the API keys are valid.' => 'जुड़ा हुआ: API कुंजियां मान्य हैं।',
            'Wallet set: your customers can pay with %s.' => 'वॉलेट सेट है: आपके ग्राहक %s से भुगतान कर सकते हैं।',
            'No wallet address yet: customers cannot pay until you add the address where you want to be paid.' => 'अभी कोई वॉलेट पता नहीं है: जब तक आप वह पता नहीं जोड़ते जहां आपको भुगतान चाहिए, ग्राहक भुगतान नहीं कर सकते।',
            'Add your wallet' => 'अपना वॉलेट जोड़ें',
            'Payment notifications are not set up: Blokbay does not know the address of this site, so payments are confirmed only when the customer comes back.' => 'भुगतान सूचनाएं सेट नहीं हैं: Blokbay को इस साइट का पता नहीं मालूम, इसलिए भुगतान की पुष्टि तभी होती है जब ग्राहक वापस आता है।',
            'Payment notifications go to another site (%s), not to this site.' => 'भुगतान सूचनाएं किसी दूसरी साइट (%s) पर जा रही हैं, इस साइट पर नहीं।',
            'Payment notifications work: last event received on %s.' => 'भुगतान सूचनाएं काम कर रही हैं: आखिरी इवेंट %s को मिला।',
            'No payment notification has reached this site yet. Send a test event from your Blokbay dashboard and reload this page.' => 'इस साइट पर अभी तक कोई भुगतान सूचना नहीं पहुंची। अपने Blokbay डैशबोर्ड से एक परीक्षण इवेंट भेजें और यह पेज फिर लोड करें।',
            'Send a test event' => 'परीक्षण इवेंट भेजें',
            'Last payment received: %1$s %2$s on %3$s.' => 'आखिरी प्राप्त भुगतान: %1$s %2$s, %3$s को।',
            'No payment received yet. Make a real test payment of 1 USD and watch it arrive in your wallet.' => 'अभी तक कोई भुगतान नहीं मिला। 1 USD का असली परीक्षण भुगतान करें और उसे अपने वॉलेट में आते देखें।',
            'Status' => 'स्थिति',
            'Make a 1 USD test payment' => '1 USD का परीक्षण भुगतान करें',
            'Your site is connected to Blokbay: the keys and the payment notifications are set up.' => 'आपकी साइट Blokbay से जुड़ गई है: कुंजियां और भुगतान सूचनाएं सेट हैं।',
            'Crypto payments are active and go straight to your wallet. We created your Blokbay account: check your inbox to open your dashboard.' => 'क्रिप्टो भुगतान सक्रिय हैं और सीधे आपके वॉलेट में जाते हैं। हमने आपका Blokbay खाता बना दिया है: डैशबोर्ड खोलने के लिए अपना इनबॉक्स देखें।',
            'The connection was cancelled. Nothing was changed.' => 'कनेक्शन रद्द कर दिया गया। कुछ भी नहीं बदला।',
            'The connection could not be verified (it expired or was started in another browser). Click the button again.' => 'कनेक्शन सत्यापित नहीं हो सका (वह समाप्त हो गया या किसी दूसरे ब्राउज़र में शुरू हुआ था)। बटन फिर दबाएं।',
            'Blokbay could not complete the connection. Try again in a minute, or paste your API keys in the advanced settings.' => 'Blokbay कनेक्शन पूरा नहीं कर सका। एक मिनट बाद फिर कोशिश करें, या उन्नत सेटिंग्स में अपनी API कुंजियां चिपकाएं।',
            'This email already has a Blokbay account. Use "Connect with Blokbay" to connect this site to it.' => 'इस ईमेल का पहले से एक Blokbay खाता है। इस साइट को उससे जोड़ने के लिए "Connect with Blokbay" इस्तेमाल करें।',
            'Too many activations from here right now. Use "Connect with Blokbay" instead, or try again later.' => 'अभी यहां से बहुत अधिक सक्रियण हुए हैं। इसके बजाय "Connect with Blokbay" इस्तेमाल करें, या बाद में कोशिश करें।',
            'The wallet address is not valid: paste an EVM address (0x followed by 40 characters).' => 'वॉलेट पता मान्य नहीं है: एक EVM पता चिपकाएं (0x के बाद 40 अक्षर)।',
            'Enter a valid email address.' => 'एक मान्य ईमेल पता दर्ज करें।',
            'One-click activation needs a public https address for this site. Paste your API keys in the advanced settings instead.' => 'एक क्लिक वाले सक्रियण के लिए इस साइट का सार्वजनिक https पता चाहिए। इसके बजाय उन्नत सेटिंग्स में अपनी API कुंजियां चिपकाएं।',
            'Connect with Blokbay' => 'Connect with Blokbay',
            'Connected to Blokbay' => 'Blokbay से जुड़ा हुआ',
            'Blokbay account: %s' => 'Blokbay खाता: %s',
            'Open the Blokbay dashboard' => 'Blokbay डैशबोर्ड खोलें',
            'Connect with Blokbay in one click' => 'एक क्लिक में Blokbay से जुड़ें',
            'Sign in to Blokbay (or create your account), confirm the wallet where you want to be paid and come back here: the keys and the payment notifications are set up for you. Nothing to copy.' => 'Blokbay में साइन इन करें (या अपना खाता बनाएं), वह वॉलेट पुष्टि करें जहां आपको भुगतान चाहिए और यहां लौट आएं: कुंजियां और भुगतान सूचनाएं अपने आप सेट हो जाती हैं। कुछ कॉपी नहीं करना।',
            'Or start with just a wallet' => 'या केवल एक वॉलेट से शुरू करें',
            'Enter the wallet address where you want to be paid and your email. Payments work right away and go straight to that wallet; we create your Blokbay account and email you the link to your dashboard.' => 'वह वॉलेट पता जहां आपको भुगतान चाहिए और अपना ईमेल दर्ज करें। भुगतान तुरंत काम करते हैं और सीधे उसी वॉलेट में जाते हैं; हम आपका Blokbay खाता बनाते हैं और डैशबोर्ड का लिंक ईमेल करते हैं।',
            'Wallet address (EVM: Ethereum, Polygon, BNB Chain, Base, Arbitrum)' => 'वॉलेट पता (EVM: Ethereum, Polygon, BNB Chain, Base, Arbitrum)',
            'Email' => 'ईमेल',
            'Activate' => 'सक्रिय करें',
            'Only the public address: Blokbay never asks for private keys or recovery phrases. Already have a Blokbay account? Use "Connect with Blokbay".' => 'केवल सार्वजनिक पता: Blokbay कभी निजी कुंजियां या रिकवरी वाक्यांश नहीं मांगता। पहले से Blokbay खाता है? "Connect with Blokbay" इस्तेमाल करें।',
            'No wallet yet? Create one in 2 minutes.' => 'अभी वॉलेट नहीं है? 2 मिनट में बनाएं।',
            'Do not use the deposit address of an exchange: use a wallet whose keys you hold.' => 'किसी एक्सचेंज का जमा पता इस्तेमाल न करें: ऐसा वॉलेट लें जिसकी कुंजियां आपके पास हों।',
            'Which wallet to choose' => 'कौन सा वॉलेट चुनें',
            'Advanced settings: API keys (for developers)' => 'उन्नत सेटिंग्स: API कुंजियां (डेवलपर्स के लिए)',
            'These fields are filled in automatically when you connect. Paste keys by hand only if you manage them yourself.' => 'जुड़ने पर ये फ़ील्ड अपने आप भर जाते हैं। कुंजियां हाथ से तभी चिपकाएं जब आप उन्हें खुद संभालते हों।',
            'Check connection' => 'कनेक्शन जाँचें',
            'The plugin contacts blokbay.com only when you press a button: this one checks the saved keys and shows the status.' => 'प्लगइन blokbay.com से केवल तभी संपर्क करता है जब आप कोई बटन दबाते हैं: यह बटन सहेजी गई कुंजियाँ जाँचता है और स्थिति दिखाता है।',
            'Blokbay could not be reached, so the status cannot be shown. Try again in a minute.' => 'Blokbay तक पहुँचा नहीं जा सका, इसलिए स्थिति नहीं दिखाई जा सकती। एक मिनट बाद फिर से कोशिश करें।',
        ],
        'ko_KR' => [
            'Sorry, you are not allowed to do that.' => '죄송합니다. 이 작업을 수행할 권한이 없습니다.',
            'OK:' => '정상:',
            'To do:' => '할 일:',
            'Blokbay does not accept the saved secret key (it was replaced or mistyped): payments cannot be created.' => 'Blokbay가 저장된 비밀 키를 받아들이지 않습니다(교체되었거나 잘못 입력됨). 결제를 만들 수 없습니다.',
            'Connect again' => '다시 연결',
            'Connected: the API keys are valid.' => '연결됨: API 키가 유효합니다.',
            'Wallet set: your customers can pay with %s.' => '지갑 설정됨: 고객이 %s(으)로 결제할 수 있습니다.',
            'No wallet address yet: customers cannot pay until you add the address where you want to be paid.' => '아직 지갑 주소가 없습니다. 결제받을 주소를 추가하기 전에는 고객이 결제할 수 없습니다.',
            'Add your wallet' => '지갑 추가',
            'Payment notifications are not set up: Blokbay does not know the address of this site, so payments are confirmed only when the customer comes back.' => '결제 알림이 설정되지 않았습니다. Blokbay가 이 사이트의 주소를 모르기 때문에 고객이 돌아올 때만 결제가 확인됩니다.',
            'Payment notifications go to another site (%s), not to this site.' => '결제 알림이 이 사이트가 아닌 다른 사이트(%s)로 전송되고 있습니다.',
            'Payment notifications work: last event received on %s.' => '결제 알림이 정상 작동합니다. 마지막 이벤트 수신: %s.',
            'No payment notification has reached this site yet. Send a test event from your Blokbay dashboard and reload this page.' => '아직 이 사이트에 도착한 결제 알림이 없습니다. Blokbay 대시보드에서 테스트 이벤트를 보내고 이 페이지를 새로 고치세요.',
            'Send a test event' => '테스트 이벤트 보내기',
            'Last payment received: %1$s %2$s on %3$s.' => '마지막으로 받은 결제: %1$s %2$s, %3$s.',
            'No payment received yet. Make a real test payment of 1 USD and watch it arrive in your wallet.' => '아직 받은 결제가 없습니다. 1 USD 실제 테스트 결제를 하고 지갑에 도착하는 것을 확인하세요.',
            'Status' => '상태',
            'Make a 1 USD test payment' => '1 USD 테스트 결제하기',
            'Your site is connected to Blokbay: the keys and the payment notifications are set up.' => '사이트가 Blokbay에 연결되었습니다. 키와 결제 알림이 설정되었습니다.',
            'Crypto payments are active and go straight to your wallet. We created your Blokbay account: check your inbox to open your dashboard.' => '암호화폐 결제가 활성화되어 지갑으로 바로 들어옵니다. Blokbay 계정을 만들었습니다. 받은편지함을 확인해 대시보드를 여세요.',
            'The connection was cancelled. Nothing was changed.' => '연결이 취소되었습니다. 변경된 것은 없습니다.',
            'The connection could not be verified (it expired or was started in another browser). Click the button again.' => '연결을 확인할 수 없습니다(만료되었거나 다른 브라우저에서 시작됨). 버튼을 다시 누르세요.',
            'Blokbay could not complete the connection. Try again in a minute, or paste your API keys in the advanced settings.' => 'Blokbay가 연결을 완료하지 못했습니다. 1분 뒤에 다시 시도하거나 고급 설정에 API 키를 붙여 넣으세요.',
            'This email already has a Blokbay account. Use "Connect with Blokbay" to connect this site to it.' => '이 이메일에는 이미 Blokbay 계정이 있습니다. "Connect with Blokbay"로 이 사이트를 그 계정에 연결하세요.',
            'Too many activations from here right now. Use "Connect with Blokbay" instead, or try again later.' => '지금 이곳에서의 활성화가 너무 많습니다. 대신 "Connect with Blokbay"를 사용하거나 나중에 다시 시도하세요.',
            'The wallet address is not valid: paste an EVM address (0x followed by 40 characters).' => '지갑 주소가 올바르지 않습니다. EVM 주소(0x 뒤 40자)를 붙여 넣으세요.',
            'Enter a valid email address.' => '올바른 이메일 주소를 입력하세요.',
            'One-click activation needs a public https address for this site. Paste your API keys in the advanced settings instead.' => '원클릭 활성화에는 이 사이트의 공개 https 주소가 필요합니다. 대신 고급 설정에 API 키를 붙여 넣으세요.',
            'Connect with Blokbay' => 'Connect with Blokbay',
            'Connected to Blokbay' => 'Blokbay에 연결됨',
            'Blokbay account: %s' => 'Blokbay 계정: %s',
            'Open the Blokbay dashboard' => 'Blokbay 대시보드 열기',
            'Connect with Blokbay in one click' => '클릭 한 번으로 Blokbay에 연결',
            'Sign in to Blokbay (or create your account), confirm the wallet where you want to be paid and come back here: the keys and the payment notifications are set up for you. Nothing to copy.' => 'Blokbay에 로그인(또는 계정 생성)하고 결제받을 지갑을 확인한 뒤 이곳으로 돌아오세요. 키와 결제 알림이 자동으로 설정됩니다. 복사할 것이 없습니다.',
            'Or start with just a wallet' => '또는 지갑만으로 시작하기',
            'Enter the wallet address where you want to be paid and your email. Payments work right away and go straight to that wallet; we create your Blokbay account and email you the link to your dashboard.' => '결제받을 지갑 주소와 이메일을 입력하세요. 결제는 바로 작동하며 그 지갑으로 직접 들어옵니다. Blokbay 계정을 만들어 대시보드 링크를 이메일로 보내드립니다.',
            'Wallet address (EVM: Ethereum, Polygon, BNB Chain, Base, Arbitrum)' => '지갑 주소 (EVM: Ethereum, Polygon, BNB Chain, Base, Arbitrum)',
            'Email' => '이메일',
            'Activate' => '활성화',
            'Only the public address: Blokbay never asks for private keys or recovery phrases. Already have a Blokbay account? Use "Connect with Blokbay".' => '공개 주소만 입력하세요. Blokbay는 개인 키나 복구 문구를 절대 요청하지 않습니다. 이미 Blokbay 계정이 있나요? "Connect with Blokbay"를 사용하세요.',
            'No wallet yet? Create one in 2 minutes.' => '아직 지갑이 없나요? 2분이면 만들 수 있습니다.',
            'Do not use the deposit address of an exchange: use a wallet whose keys you hold.' => '거래소 입금 주소는 사용하지 말고, 키를 직접 보관하는 지갑을 사용하세요.',
            'Which wallet to choose' => '어떤 지갑을 고를까',
            'Advanced settings: API keys (for developers)' => '고급 설정: API 키 (개발자용)',
            'These fields are filled in automatically when you connect. Paste keys by hand only if you manage them yourself.' => '연결하면 이 필드는 자동으로 채워집니다. 키를 직접 관리하는 경우에만 수동으로 붙여 넣으세요.',
            'Check connection' => '연결 확인',
            'The plugin contacts blokbay.com only when you press a button: this one checks the saved keys and shows the status.' => '플러그인은 버튼을 누를 때만 blokbay.com에 연결합니다. 이 버튼은 저장된 키를 확인하고 상태를 보여 줍니다.',
            'Blokbay could not be reached, so the status cannot be shown. Try again in a minute.' => 'Blokbay에 연결할 수 없어 상태를 표시할 수 없습니다. 1분 후에 다시 시도하세요.',
        ],
        'tr_TR' => [
            'Sorry, you are not allowed to do that.' => 'Üzgünüz, bunu yapma iznin yok.',
            'OK:' => 'Tamam:',
            'To do:' => 'Yapılacak:',
            'Blokbay does not accept the saved secret key (it was replaced or mistyped): payments cannot be created.' => 'Blokbay kayıtlı gizli anahtarı kabul etmiyor (değiştirilmiş veya yanlış yazılmış): ödeme oluşturulamıyor.',
            'Connect again' => 'Yeniden bağla',
            'Connected: the API keys are valid.' => 'Bağlı: API anahtarları geçerli.',
            'Wallet set: your customers can pay with %s.' => 'Cüzdan ayarlı: müşterilerin %s ile ödeyebilir.',
            'No wallet address yet: customers cannot pay until you add the address where you want to be paid.' => 'Henüz cüzdan adresi yok: ödeme almak istediğin adresi ekleyene kadar müşteriler ödeme yapamaz.',
            'Add your wallet' => 'Cüzdanını ekle',
            'Payment notifications are not set up: Blokbay does not know the address of this site, so payments are confirmed only when the customer comes back.' => 'Ödeme bildirimleri ayarlı değil: Blokbay bu sitenin adresini bilmiyor, bu yüzden ödemeler yalnızca müşteri geri döndüğünde onaylanır.',
            'Payment notifications go to another site (%s), not to this site.' => 'Ödeme bildirimleri bu siteye değil, başka bir siteye (%s) gidiyor.',
            'Payment notifications work: last event received on %s.' => 'Ödeme bildirimleri çalışıyor: son olay %s tarihinde alındı.',
            'No payment notification has reached this site yet. Send a test event from your Blokbay dashboard and reload this page.' => 'Bu siteye henüz hiçbir ödeme bildirimi ulaşmadı. Blokbay panelinden bir test olayı gönder ve bu sayfayı yenile.',
            'Send a test event' => 'Test olayı gönder',
            'Last payment received: %1$s %2$s on %3$s.' => 'Son alınan ödeme: %1$s %2$s, %3$s.',
            'No payment received yet. Make a real test payment of 1 USD and watch it arrive in your wallet.' => 'Henüz ödeme alınmadı. 1 USD tutarında gerçek bir test ödemesi yap ve cüzdanına ulaşmasını izle.',
            'Status' => 'Durum',
            'Make a 1 USD test payment' => '1 USD tutarında test ödemesi yap',
            'Your site is connected to Blokbay: the keys and the payment notifications are set up.' => 'Siten Blokbay\'e bağlandı: anahtarlar ve ödeme bildirimleri ayarlandı.',
            'Crypto payments are active and go straight to your wallet. We created your Blokbay account: check your inbox to open your dashboard.' => 'Kripto ödemeler etkin ve doğrudan cüzdanına gidiyor. Blokbay hesabını oluşturduk: panelini açmak için gelen kutunu kontrol et.',
            'The connection was cancelled. Nothing was changed.' => 'Bağlantı iptal edildi. Hiçbir şey değişmedi.',
            'The connection could not be verified (it expired or was started in another browser). Click the button again.' => 'Bağlantı doğrulanamadı (süresi doldu veya başka bir tarayıcıda başlatıldı). Düğmeye tekrar bas.',
            'Blokbay could not complete the connection. Try again in a minute, or paste your API keys in the advanced settings.' => 'Blokbay bağlantıyı tamamlayamadı. Bir dakika sonra tekrar dene veya API anahtarlarını gelişmiş ayarlara yapıştır.',
            'This email already has a Blokbay account. Use "Connect with Blokbay" to connect this site to it.' => 'Bu e-postanın zaten bir Blokbay hesabı var. Bu siteyi ona bağlamak için "Connect with Blokbay" seçeneğini kullan.',
            'Too many activations from here right now. Use "Connect with Blokbay" instead, or try again later.' => 'Şu anda buradan çok fazla etkinleştirme yapıldı. Bunun yerine "Connect with Blokbay" seçeneğini kullan veya daha sonra tekrar dene.',
            'The wallet address is not valid: paste an EVM address (0x followed by 40 characters).' => 'Cüzdan adresi geçerli değil: bir EVM adresi yapıştır (0x ve ardından 40 karakter).',
            'Enter a valid email address.' => 'Geçerli bir e-posta adresi gir.',
            'One-click activation needs a public https address for this site. Paste your API keys in the advanced settings instead.' => 'Tek tıkla etkinleştirme için bu sitenin herkese açık bir https adresi olmalı. Bunun yerine API anahtarlarını gelişmiş ayarlara yapıştır.',
            'Connect with Blokbay' => 'Connect with Blokbay',
            'Connected to Blokbay' => 'Blokbay\'e bağlı',
            'Blokbay account: %s' => 'Blokbay hesabı: %s',
            'Open the Blokbay dashboard' => 'Blokbay panelini aç',
            'Connect with Blokbay in one click' => 'Tek tıkla Blokbay\'e bağlan',
            'Sign in to Blokbay (or create your account), confirm the wallet where you want to be paid and come back here: the keys and the payment notifications are set up for you. Nothing to copy.' => 'Blokbay\'e giriş yap (veya hesabını oluştur), ödeme almak istediğin cüzdanı onayla ve buraya dön: anahtarlar ve ödeme bildirimleri senin için ayarlanır. Kopyalanacak bir şey yok.',
            'Or start with just a wallet' => 'Ya da yalnızca bir cüzdanla başla',
            'Enter the wallet address where you want to be paid and your email. Payments work right away and go straight to that wallet; we create your Blokbay account and email you the link to your dashboard.' => 'Ödeme almak istediğin cüzdan adresini ve e-postanı gir. Ödemeler hemen çalışır ve doğrudan o cüzdana gider; Blokbay hesabını oluşturur ve panel bağlantısını e-postayla göndeririz.',
            'Wallet address (EVM: Ethereum, Polygon, BNB Chain, Base, Arbitrum)' => 'Cüzdan adresi (EVM: Ethereum, Polygon, BNB Chain, Base, Arbitrum)',
            'Email' => 'E-posta',
            'Activate' => 'Etkinleştir',
            'Only the public address: Blokbay never asks for private keys or recovery phrases. Already have a Blokbay account? Use "Connect with Blokbay".' => 'Yalnızca açık adres: Blokbay asla özel anahtar veya kurtarma ifadesi istemez. Zaten bir Blokbay hesabın var mı? "Connect with Blokbay" seçeneğini kullan.',
            'No wallet yet? Create one in 2 minutes.' => 'Henüz cüzdanın yok mu? 2 dakikada oluştur.',
            'Do not use the deposit address of an exchange: use a wallet whose keys you hold.' => 'Bir borsanın yatırma adresini kullanma: anahtarları sende olan bir cüzdan kullan.',
            'Which wallet to choose' => 'Hangi cüzdanı seçmeli',
            'Advanced settings: API keys (for developers)' => 'Gelişmiş ayarlar: API anahtarları (geliştiriciler için)',
            'These fields are filled in automatically when you connect. Paste keys by hand only if you manage them yourself.' => 'Bu alanlar bağlandığında otomatik olarak doldurulur. Anahtarları yalnızca kendin yönetiyorsan elle yapıştır.',
            'Check connection' => 'Bağlantıyı kontrol et',
            'The plugin contacts blokbay.com only when you press a button: this one checks the saved keys and shows the status.' => 'Eklenti blokbay.com ile yalnızca bir düğmeye bastığınızda iletişim kurar: bu düğme kayıtlı anahtarları kontrol eder ve durumu gösterir.',
            'Blokbay could not be reached, so the status cannot be shown. Try again in a minute.' => 'Blokbay’e ulaşılamadı, bu yüzden durum gösterilemiyor. Bir dakika sonra tekrar deneyin.',
        ],
        'id_ID' => [
            'Sorry, you are not allowed to do that.' => 'Maaf, kamu tidak diizinkan melakukan itu.',
            'OK:' => 'OK:',
            'To do:' => 'Perlu dilakukan:',
            'Blokbay does not accept the saved secret key (it was replaced or mistyped): payments cannot be created.' => 'Blokbay tidak menerima kunci rahasia yang tersimpan (sudah diganti atau salah ketik): pembayaran tidak bisa dibuat.',
            'Connect again' => 'Hubungkan lagi',
            'Connected: the API keys are valid.' => 'Terhubung: kunci API valid.',
            'Wallet set: your customers can pay with %s.' => 'Wallet sudah diatur: pelangganmu bisa membayar dengan %s.',
            'No wallet address yet: customers cannot pay until you add the address where you want to be paid.' => 'Belum ada alamat wallet: pelanggan tidak bisa membayar sampai kamu menambahkan alamat tempat kamu ingin dibayar.',
            'Add your wallet' => 'Tambahkan wallet-mu',
            'Payment notifications are not set up: Blokbay does not know the address of this site, so payments are confirmed only when the customer comes back.' => 'Notifikasi pembayaran belum diatur: Blokbay tidak mengetahui alamat situs ini, jadi pembayaran baru dikonfirmasi saat pelanggan kembali.',
            'Payment notifications go to another site (%s), not to this site.' => 'Notifikasi pembayaran dikirim ke situs lain (%s), bukan ke situs ini.',
            'Payment notifications work: last event received on %s.' => 'Notifikasi pembayaran berfungsi: event terakhir diterima pada %s.',
            'No payment notification has reached this site yet. Send a test event from your Blokbay dashboard and reload this page.' => 'Belum ada notifikasi pembayaran yang sampai ke situs ini. Kirim event uji dari dasbor Blokbay-mu lalu muat ulang halaman ini.',
            'Send a test event' => 'Kirim event uji',
            'Last payment received: %1$s %2$s on %3$s.' => 'Pembayaran terakhir diterima: %1$s %2$s pada %3$s.',
            'No payment received yet. Make a real test payment of 1 USD and watch it arrive in your wallet.' => 'Belum ada pembayaran diterima. Lakukan pembayaran uji sungguhan sebesar 1 USD dan lihat pembayaran itu tiba di wallet-mu.',
            'Status' => 'Status',
            'Make a 1 USD test payment' => 'Lakukan pembayaran uji 1 USD',
            'Your site is connected to Blokbay: the keys and the payment notifications are set up.' => 'Situsmu terhubung ke Blokbay: kunci dan notifikasi pembayaran sudah diatur.',
            'Crypto payments are active and go straight to your wallet. We created your Blokbay account: check your inbox to open your dashboard.' => 'Pembayaran kripto aktif dan langsung masuk ke wallet-mu. Kami sudah membuat akun Blokbay-mu: periksa kotak masuk untuk membuka dasbormu.',
            'The connection was cancelled. Nothing was changed.' => 'Koneksi dibatalkan. Tidak ada yang diubah.',
            'The connection could not be verified (it expired or was started in another browser). Click the button again.' => 'Koneksi tidak dapat diverifikasi (kedaluwarsa atau dimulai di browser lain). Klik tombolnya lagi.',
            'Blokbay could not complete the connection. Try again in a minute, or paste your API keys in the advanced settings.' => 'Blokbay tidak dapat menyelesaikan koneksi. Coba lagi dalam satu menit, atau tempel kunci API-mu di pengaturan lanjutan.',
            'This email already has a Blokbay account. Use "Connect with Blokbay" to connect this site to it.' => 'Email ini sudah punya akun Blokbay. Gunakan "Connect with Blokbay" untuk menghubungkan situs ini ke akun itu.',
            'Too many activations from here right now. Use "Connect with Blokbay" instead, or try again later.' => 'Terlalu banyak aktivasi dari sini saat ini. Gunakan "Connect with Blokbay", atau coba lagi nanti.',
            'The wallet address is not valid: paste an EVM address (0x followed by 40 characters).' => 'Alamat wallet tidak valid: tempel alamat EVM (0x diikuti 40 karakter).',
            'Enter a valid email address.' => 'Masukkan alamat email yang valid.',
            'One-click activation needs a public https address for this site. Paste your API keys in the advanced settings instead.' => 'Aktivasi satu klik memerlukan alamat https publik untuk situs ini. Tempel kunci API-mu di pengaturan lanjutan.',
            'Connect with Blokbay' => 'Connect with Blokbay',
            'Connected to Blokbay' => 'Terhubung ke Blokbay',
            'Blokbay account: %s' => 'Akun Blokbay: %s',
            'Open the Blokbay dashboard' => 'Buka dasbor Blokbay',
            'Connect with Blokbay in one click' => 'Hubungkan ke Blokbay dengan satu klik',
            'Sign in to Blokbay (or create your account), confirm the wallet where you want to be paid and come back here: the keys and the payment notifications are set up for you. Nothing to copy.' => 'Masuk ke Blokbay (atau buat akunmu), konfirmasi wallet tempat kamu ingin dibayar, lalu kembali ke sini: kunci dan notifikasi pembayaran diatur untukmu. Tidak ada yang perlu disalin.',
            'Or start with just a wallet' => 'Atau mulai hanya dengan wallet',
            'Enter the wallet address where you want to be paid and your email. Payments work right away and go straight to that wallet; we create your Blokbay account and email you the link to your dashboard.' => 'Masukkan alamat wallet tempat kamu ingin dibayar dan emailmu. Pembayaran langsung berfungsi dan masuk ke wallet itu; kami membuat akun Blokbay-mu dan mengirim tautan dasbor lewat email.',
            'Wallet address (EVM: Ethereum, Polygon, BNB Chain, Base, Arbitrum)' => 'Alamat wallet (EVM: Ethereum, Polygon, BNB Chain, Base, Arbitrum)',
            'Email' => 'Email',
            'Activate' => 'Aktifkan',
            'Only the public address: Blokbay never asks for private keys or recovery phrases. Already have a Blokbay account? Use "Connect with Blokbay".' => 'Hanya alamat publik: Blokbay tidak pernah meminta private key atau frasa pemulihan. Sudah punya akun Blokbay? Gunakan "Connect with Blokbay".',
            'No wallet yet? Create one in 2 minutes.' => 'Belum punya wallet? Buat dalam 2 menit.',
            'Do not use the deposit address of an exchange: use a wallet whose keys you hold.' => 'Jangan gunakan alamat deposit exchange: gunakan wallet yang kuncinya kamu pegang sendiri.',
            'Which wallet to choose' => 'Wallet mana yang dipilih',
            'Advanced settings: API keys (for developers)' => 'Pengaturan lanjutan: kunci API (untuk developer)',
            'These fields are filled in automatically when you connect. Paste keys by hand only if you manage them yourself.' => 'Kolom ini terisi otomatis saat kamu menghubungkan. Tempel kunci secara manual hanya jika kamu mengelolanya sendiri.',
            'Check connection' => 'Periksa koneksi',
            'The plugin contacts blokbay.com only when you press a button: this one checks the saved keys and shows the status.' => 'Plugin menghubungi blokbay.com hanya saat Anda menekan tombol: tombol ini memeriksa kunci yang tersimpan dan menampilkan status.',
            'Blokbay could not be reached, so the status cannot be shown. Try again in a minute.' => 'Blokbay tidak dapat dihubungi, jadi status tidak dapat ditampilkan. Coba lagi dalam satu menit.',
        ],
        'ar' => [
            'Sorry, you are not allowed to do that.' => 'عذرًا، غير مسموح لك بفعل ذلك.',
            'OK:' => 'سليم:',
            'To do:' => 'مطلوب:',
            'Blokbay does not accept the saved secret key (it was replaced or mistyped): payments cannot be created.' => 'لا يقبل Blokbay المفتاح السري المحفوظ (تم استبداله أو كُتب خطأ): لا يمكن إنشاء المدفوعات.',
            'Connect again' => 'أعد الربط',
            'Connected: the API keys are valid.' => 'متصل: مفاتيح API صالحة.',
            'Wallet set: your customers can pay with %s.' => 'المحفظة مضبوطة: يمكن لعملائك الدفع بـ %s.',
            'No wallet address yet: customers cannot pay until you add the address where you want to be paid.' => 'لا يوجد عنوان محفظة بعد: لن يتمكن العملاء من الدفع حتى تضيف العنوان الذي تريد استلام المدفوعات عليه.',
            'Add your wallet' => 'أضف محفظتك',
            'Payment notifications are not set up: Blokbay does not know the address of this site, so payments are confirmed only when the customer comes back.' => 'إشعارات الدفع غير مضبوطة: لا يعرف Blokbay عنوان هذا الموقع، لذا لا تُؤكَّد المدفوعات إلا عند عودة العميل.',
            'Payment notifications go to another site (%s), not to this site.' => 'إشعارات الدفع تذهب إلى موقع آخر (%s) لا إلى هذا الموقع.',
            'Payment notifications work: last event received on %s.' => 'إشعارات الدفع تعمل: آخر حدث استُلم في %s.',
            'No payment notification has reached this site yet. Send a test event from your Blokbay dashboard and reload this page.' => 'لم يصل أي إشعار دفع إلى هذا الموقع بعد. أرسل حدثًا تجريبيًا من لوحة تحكم Blokbay ثم أعد تحميل هذه الصفحة.',
            'Send a test event' => 'أرسل حدثًا تجريبيًا',
            'Last payment received: %1$s %2$s on %3$s.' => 'آخر دفعة مستلمة: %1$s %2$s في %3$s.',
            'No payment received yet. Make a real test payment of 1 USD and watch it arrive in your wallet.' => 'لم تُستلم أي دفعة بعد. نفّذ دفعة تجريبية حقيقية بقيمة 1 USD وشاهدها تصل إلى محفظتك.',
            'Status' => 'الحالة',
            'Make a 1 USD test payment' => 'نفّذ دفعة تجريبية بقيمة 1 USD',
            'Your site is connected to Blokbay: the keys and the payment notifications are set up.' => 'موقعك مرتبط بـ Blokbay: المفاتيح وإشعارات الدفع مضبوطة.',
            'Crypto payments are active and go straight to your wallet. We created your Blokbay account: check your inbox to open your dashboard.' => 'مدفوعات العملات الرقمية مفعّلة وتصل مباشرة إلى محفظتك. أنشأنا حسابك في Blokbay: تفقد بريدك لفتح لوحة التحكم.',
            'The connection was cancelled. Nothing was changed.' => 'أُلغي الربط. لم يتغير شيء.',
            'The connection could not be verified (it expired or was started in another browser). Click the button again.' => 'تعذّر التحقق من الربط (انتهت صلاحيته أو بدأ في متصفح آخر). اضغط الزر مرة أخرى.',
            'Blokbay could not complete the connection. Try again in a minute, or paste your API keys in the advanced settings.' => 'لم يتمكن Blokbay من إكمال الربط. حاول مجددًا بعد دقيقة، أو الصق مفاتيح API في الإعدادات المتقدمة.',
            'This email already has a Blokbay account. Use "Connect with Blokbay" to connect this site to it.' => 'لهذا البريد الإلكتروني حساب في Blokbay بالفعل. استخدم «Connect with Blokbay» لربط هذا الموقع به.',
            'Too many activations from here right now. Use "Connect with Blokbay" instead, or try again later.' => 'عمليات تفعيل كثيرة من هنا حاليًا. استخدم «Connect with Blokbay» بدلًا من ذلك، أو حاول لاحقًا.',
            'The wallet address is not valid: paste an EVM address (0x followed by 40 characters).' => 'عنوان المحفظة غير صالح: الصق عنوان EVM (0x متبوعًا بـ 40 حرفًا).',
            'Enter a valid email address.' => 'أدخل عنوان بريد إلكتروني صالحًا.',
            'One-click activation needs a public https address for this site. Paste your API keys in the advanced settings instead.' => 'التفعيل بنقرة واحدة يحتاج إلى عنوان https عام لهذا الموقع. الصق مفاتيح API في الإعدادات المتقدمة بدلًا من ذلك.',
            'Connect with Blokbay' => 'Connect with Blokbay',
            'Connected to Blokbay' => 'مرتبط بـ Blokbay',
            'Blokbay account: %s' => 'حساب Blokbay: %s',
            'Open the Blokbay dashboard' => 'افتح لوحة تحكم Blokbay',
            'Connect with Blokbay in one click' => 'اربط بـ Blokbay بنقرة واحدة',
            'Sign in to Blokbay (or create your account), confirm the wallet where you want to be paid and come back here: the keys and the payment notifications are set up for you. Nothing to copy.' => 'سجّل الدخول إلى Blokbay (أو أنشئ حسابك)، أكّد المحفظة التي تريد استلام المدفوعات عليها ثم عد إلى هنا: تُضبط المفاتيح وإشعارات الدفع تلقائيًا. لا شيء تنسخه.',
            'Or start with just a wallet' => 'أو ابدأ بمحفظة فقط',
            'Enter the wallet address where you want to be paid and your email. Payments work right away and go straight to that wallet; we create your Blokbay account and email you the link to your dashboard.' => 'أدخل عنوان المحفظة التي تريد استلام المدفوعات عليها وبريدك الإلكتروني. تعمل المدفوعات فورًا وتصل مباشرة إلى تلك المحفظة؛ ننشئ حسابك في Blokbay ونرسل إليك رابط لوحة التحكم بالبريد.',
            'Wallet address (EVM: Ethereum, Polygon, BNB Chain, Base, Arbitrum)' => 'عنوان المحفظة (EVM: Ethereum، Polygon، BNB Chain، Base، Arbitrum)',
            'Email' => 'البريد الإلكتروني',
            'Activate' => 'تفعيل',
            'Only the public address: Blokbay never asks for private keys or recovery phrases. Already have a Blokbay account? Use "Connect with Blokbay".' => 'العنوان العام فقط: لا يطلب Blokbay أبدًا مفاتيح خاصة أو عبارات استرداد. لديك حساب في Blokbay بالفعل؟ استخدم «Connect with Blokbay».',
            'No wallet yet? Create one in 2 minutes.' => 'ليست لديك محفظة بعد؟ أنشئها في دقيقتين.',
            'Do not use the deposit address of an exchange: use a wallet whose keys you hold.' => 'لا تستخدم عنوان الإيداع في منصة تداول: استخدم محفظة تملك أنت مفاتيحها.',
            'Which wallet to choose' => 'أي محفظة تختار',
            'Advanced settings: API keys (for developers)' => 'إعدادات متقدمة: مفاتيح API (للمطورين)',
            'These fields are filled in automatically when you connect. Paste keys by hand only if you manage them yourself.' => 'تُملأ هذه الحقول تلقائيًا عند الربط. الصق المفاتيح يدويًا فقط إذا كنت تديرها بنفسك.',
            'Check connection' => 'التحقق من الاتصال',
            'The plugin contacts blokbay.com only when you press a button: this one checks the saved keys and shows the status.' => 'لا تتصل الإضافة بـ blokbay.com إلا عندما تضغط على زر: هذا الزر يتحقق من المفاتيح المحفوظة ويعرض الحالة.',
            'Blokbay could not be reached, so the status cannot be shown. Try again in a minute.' => 'تعذّر الوصول إلى Blokbay، لذلك لا يمكن عرض الحالة. حاول مرة أخرى بعد دقيقة.',
        ],
        'vi' => [
            'Sorry, you are not allowed to do that.' => 'Rất tiếc, bạn không được phép làm việc này.',
            'OK:' => 'Ổn:',
            'To do:' => 'Cần làm:',
            'Blokbay does not accept the saved secret key (it was replaced or mistyped): payments cannot be created.' => 'Blokbay không chấp nhận khóa bí mật đã lưu (khóa đã bị thay hoặc nhập sai): không thể tạo thanh toán.',
            'Connect again' => 'Kết nối lại',
            'Connected: the API keys are valid.' => 'Đã kết nối: các khóa API hợp lệ.',
            'Wallet set: your customers can pay with %s.' => 'Đã thiết lập ví: khách hàng của bạn có thể thanh toán bằng %s.',
            'No wallet address yet: customers cannot pay until you add the address where you want to be paid.' => 'Chưa có địa chỉ ví: khách hàng không thể thanh toán cho đến khi bạn thêm địa chỉ nhận tiền.',
            'Add your wallet' => 'Thêm ví của bạn',
            'Payment notifications are not set up: Blokbay does not know the address of this site, so payments are confirmed only when the customer comes back.' => 'Thông báo thanh toán chưa được thiết lập: Blokbay không biết địa chỉ của trang web này, nên thanh toán chỉ được xác nhận khi khách hàng quay lại.',
            'Payment notifications go to another site (%s), not to this site.' => 'Thông báo thanh toán được gửi tới một trang web khác (%s), không phải trang này.',
            'Payment notifications work: last event received on %s.' => 'Thông báo thanh toán hoạt động: sự kiện gần nhất nhận lúc %s.',
            'No payment notification has reached this site yet. Send a test event from your Blokbay dashboard and reload this page.' => 'Chưa có thông báo thanh toán nào tới trang web này. Hãy gửi một sự kiện thử từ bảng điều khiển Blokbay rồi tải lại trang này.',
            'Send a test event' => 'Gửi sự kiện thử',
            'Last payment received: %1$s %2$s on %3$s.' => 'Khoản thanh toán gần nhất đã nhận: %1$s %2$s vào %3$s.',
            'No payment received yet. Make a real test payment of 1 USD and watch it arrive in your wallet.' => 'Chưa nhận được khoản thanh toán nào. Hãy thực hiện một khoản thanh toán thử thật 1 USD và xem nó về ví của bạn.',
            'Status' => 'Trạng thái',
            'Make a 1 USD test payment' => 'Thực hiện thanh toán thử 1 USD',
            'Your site is connected to Blokbay: the keys and the payment notifications are set up.' => 'Trang web của bạn đã kết nối với Blokbay: khóa và thông báo thanh toán đã được thiết lập.',
            'Crypto payments are active and go straight to your wallet. We created your Blokbay account: check your inbox to open your dashboard.' => 'Thanh toán crypto đã bật và đi thẳng vào ví của bạn. Chúng tôi đã tạo tài khoản Blokbay cho bạn: hãy kiểm tra hộp thư để mở bảng điều khiển.',
            'The connection was cancelled. Nothing was changed.' => 'Kết nối đã bị hủy. Không có gì thay đổi.',
            'The connection could not be verified (it expired or was started in another browser). Click the button again.' => 'Không thể xác minh kết nối (đã hết hạn hoặc được bắt đầu ở trình duyệt khác). Hãy nhấn nút lần nữa.',
            'Blokbay could not complete the connection. Try again in a minute, or paste your API keys in the advanced settings.' => 'Blokbay không thể hoàn tất kết nối. Hãy thử lại sau một phút, hoặc dán các khóa API vào phần cài đặt nâng cao.',
            'This email already has a Blokbay account. Use "Connect with Blokbay" to connect this site to it.' => 'Email này đã có tài khoản Blokbay. Hãy dùng "Connect with Blokbay" để kết nối trang web này với tài khoản đó.',
            'Too many activations from here right now. Use "Connect with Blokbay" instead, or try again later.' => 'Hiện có quá nhiều lượt kích hoạt từ đây. Hãy dùng "Connect with Blokbay", hoặc thử lại sau.',
            'The wallet address is not valid: paste an EVM address (0x followed by 40 characters).' => 'Địa chỉ ví không hợp lệ: hãy dán một địa chỉ EVM (0x theo sau là 40 ký tự).',
            'Enter a valid email address.' => 'Nhập một địa chỉ email hợp lệ.',
            'One-click activation needs a public https address for this site. Paste your API keys in the advanced settings instead.' => 'Kích hoạt một lần nhấp cần địa chỉ https công khai cho trang web này. Thay vào đó hãy dán các khóa API vào phần cài đặt nâng cao.',
            'Connect with Blokbay' => 'Connect with Blokbay',
            'Connected to Blokbay' => 'Đã kết nối với Blokbay',
            'Blokbay account: %s' => 'Tài khoản Blokbay: %s',
            'Open the Blokbay dashboard' => 'Mở bảng điều khiển Blokbay',
            'Connect with Blokbay in one click' => 'Kết nối với Blokbay chỉ bằng một cú nhấp',
            'Sign in to Blokbay (or create your account), confirm the wallet where you want to be paid and come back here: the keys and the payment notifications are set up for you. Nothing to copy.' => 'Đăng nhập Blokbay (hoặc tạo tài khoản), xác nhận ví bạn muốn nhận tiền rồi quay lại đây: khóa và thông báo thanh toán được thiết lập sẵn cho bạn. Không cần sao chép gì.',
            'Or start with just a wallet' => 'Hoặc bắt đầu chỉ với một ví',
            'Enter the wallet address where you want to be paid and your email. Payments work right away and go straight to that wallet; we create your Blokbay account and email you the link to your dashboard.' => 'Nhập địa chỉ ví bạn muốn nhận tiền và email của bạn. Thanh toán hoạt động ngay và đi thẳng vào ví đó; chúng tôi tạo tài khoản Blokbay và gửi email cho bạn liên kết tới bảng điều khiển.',
            'Wallet address (EVM: Ethereum, Polygon, BNB Chain, Base, Arbitrum)' => 'Địa chỉ ví (EVM: Ethereum, Polygon, BNB Chain, Base, Arbitrum)',
            'Email' => 'Email',
            'Activate' => 'Kích hoạt',
            'Only the public address: Blokbay never asks for private keys or recovery phrases. Already have a Blokbay account? Use "Connect with Blokbay".' => 'Chỉ địa chỉ công khai: Blokbay không bao giờ hỏi khóa riêng tư hay cụm từ khôi phục. Đã có tài khoản Blokbay? Hãy dùng "Connect with Blokbay".',
            'No wallet yet? Create one in 2 minutes.' => 'Chưa có ví? Tạo ví trong 2 phút.',
            'Do not use the deposit address of an exchange: use a wallet whose keys you hold.' => 'Đừng dùng địa chỉ nạp tiền của sàn giao dịch: hãy dùng ví mà bạn tự giữ khóa.',
            'Which wallet to choose' => 'Nên chọn ví nào',
            'Advanced settings: API keys (for developers)' => 'Cài đặt nâng cao: khóa API (dành cho nhà phát triển)',
            'These fields are filled in automatically when you connect. Paste keys by hand only if you manage them yourself.' => 'Các trường này được điền tự động khi bạn kết nối. Chỉ dán khóa bằng tay nếu bạn tự quản lý chúng.',
            'Check connection' => 'Kiểm tra kết nối',
            'The plugin contacts blokbay.com only when you press a button: this one checks the saved keys and shows the status.' => 'Plugin chỉ liên hệ blokbay.com khi bạn nhấn một nút: nút này kiểm tra các khóa đã lưu và hiển thị trạng thái.',
            'Blokbay could not be reached, so the status cannot be shown. Try again in a minute.' => 'Không thể kết nối tới Blokbay nên không thể hiển thị trạng thái. Hãy thử lại sau một phút.',
        ],
        'pl_PL' => [
            'Sorry, you are not allowed to do that.' => 'Niestety nie masz uprawnień, aby to zrobić.',
            'OK:' => 'OK:',
            'To do:' => 'Do zrobienia:',
            'Blokbay does not accept the saved secret key (it was replaced or mistyped): payments cannot be created.' => 'Blokbay nie akceptuje zapisanego tajnego klucza (został zastąpiony lub błędnie wpisany): nie można tworzyć płatności.',
            'Connect again' => 'Połącz ponownie',
            'Connected: the API keys are valid.' => 'Połączono: klucze API są prawidłowe.',
            'Wallet set: your customers can pay with %s.' => 'Portfel ustawiony: Twoi klienci mogą płacić w %s.',
            'No wallet address yet: customers cannot pay until you add the address where you want to be paid.' => 'Brak adresu portfela: klienci nie mogą płacić, dopóki nie dodasz adresu, na który chcesz otrzymywać płatności.',
            'Add your wallet' => 'Dodaj swój portfel',
            'Payment notifications are not set up: Blokbay does not know the address of this site, so payments are confirmed only when the customer comes back.' => 'Powiadomienia o płatnościach nie są ustawione: Blokbay nie zna adresu tej strony, więc płatności są potwierdzane dopiero, gdy klient wróci.',
            'Payment notifications go to another site (%s), not to this site.' => 'Powiadomienia o płatnościach trafiają na inną stronę (%s), nie na tę.',
            'Payment notifications work: last event received on %s.' => 'Powiadomienia o płatnościach działają: ostatnie zdarzenie odebrano %s.',
            'No payment notification has reached this site yet. Send a test event from your Blokbay dashboard and reload this page.' => 'Na tę stronę nie dotarło jeszcze żadne powiadomienie o płatności. Wyślij zdarzenie testowe z panelu Blokbay i odśwież tę stronę.',
            'Send a test event' => 'Wyślij zdarzenie testowe',
            'Last payment received: %1$s %2$s on %3$s.' => 'Ostatnia otrzymana płatność: %1$s %2$s, %3$s.',
            'No payment received yet. Make a real test payment of 1 USD and watch it arrive in your wallet.' => 'Nie otrzymano jeszcze żadnej płatności. Zrób prawdziwą płatność testową na 1 USD i zobacz, jak trafia do Twojego portfela.',
            'Status' => 'Status',
            'Make a 1 USD test payment' => 'Zrób płatność testową na 1 USD',
            'Your site is connected to Blokbay: the keys and the payment notifications are set up.' => 'Twoja strona jest połączona z Blokbay: klucze i powiadomienia o płatnościach są ustawione.',
            'Crypto payments are active and go straight to your wallet. We created your Blokbay account: check your inbox to open your dashboard.' => 'Płatności krypto są aktywne i trafiają prosto do Twojego portfela. Utworzyliśmy Twoje konto Blokbay: sprawdź skrzynkę, aby otworzyć panel.',
            'The connection was cancelled. Nothing was changed.' => 'Połączenie zostało anulowane. Nic się nie zmieniło.',
            'The connection could not be verified (it expired or was started in another browser). Click the button again.' => 'Nie udało się zweryfikować połączenia (wygasło lub zostało rozpoczęte w innej przeglądarce). Kliknij przycisk ponownie.',
            'Blokbay could not complete the connection. Try again in a minute, or paste your API keys in the advanced settings.' => 'Blokbay nie mógł dokończyć połączenia. Spróbuj ponownie za minutę albo wklej klucze API w ustawieniach zaawansowanych.',
            'This email already has a Blokbay account. Use "Connect with Blokbay" to connect this site to it.' => 'Ten e-mail ma już konto Blokbay. Użyj „Connect with Blokbay”, aby połączyć z nim tę stronę.',
            'Too many activations from here right now. Use "Connect with Blokbay" instead, or try again later.' => 'Zbyt wiele aktywacji z tego miejsca w tej chwili. Użyj „Connect with Blokbay” albo spróbuj później.',
            'The wallet address is not valid: paste an EVM address (0x followed by 40 characters).' => 'Adres portfela jest nieprawidłowy: wklej adres EVM (0x i 40 znaków).',
            'Enter a valid email address.' => 'Wpisz prawidłowy adres e-mail.',
            'One-click activation needs a public https address for this site. Paste your API keys in the advanced settings instead.' => 'Aktywacja jednym kliknięciem wymaga publicznego adresu https tej strony. Zamiast tego wklej klucze API w ustawieniach zaawansowanych.',
            'Connect with Blokbay' => 'Connect with Blokbay',
            'Connected to Blokbay' => 'Połączono z Blokbay',
            'Blokbay account: %s' => 'Konto Blokbay: %s',
            'Open the Blokbay dashboard' => 'Otwórz panel Blokbay',
            'Connect with Blokbay in one click' => 'Połącz z Blokbay jednym kliknięciem',
            'Sign in to Blokbay (or create your account), confirm the wallet where you want to be paid and come back here: the keys and the payment notifications are set up for you. Nothing to copy.' => 'Zaloguj się do Blokbay (lub załóż konto), potwierdź portfel, na który chcesz otrzymywać płatności, i wróć tutaj: klucze i powiadomienia o płatnościach ustawią się same. Nic nie trzeba kopiować.',
            'Or start with just a wallet' => 'Albo zacznij tylko z portfelem',
            'Enter the wallet address where you want to be paid and your email. Payments work right away and go straight to that wallet; we create your Blokbay account and email you the link to your dashboard.' => 'Wpisz adres portfela, na który chcesz otrzymywać płatności, oraz swój e-mail. Płatności działają od razu i trafiają prosto do tego portfela; tworzymy Twoje konto Blokbay i wysyłamy e-mailem link do panelu.',
            'Wallet address (EVM: Ethereum, Polygon, BNB Chain, Base, Arbitrum)' => 'Adres portfela (EVM: Ethereum, Polygon, BNB Chain, Base, Arbitrum)',
            'Email' => 'E-mail',
            'Activate' => 'Aktywuj',
            'Only the public address: Blokbay never asks for private keys or recovery phrases. Already have a Blokbay account? Use "Connect with Blokbay".' => 'Tylko adres publiczny: Blokbay nigdy nie prosi o klucze prywatne ani frazy odzyskiwania. Masz już konto Blokbay? Użyj „Connect with Blokbay”.',
            'No wallet yet? Create one in 2 minutes.' => 'Nie masz jeszcze portfela? Załóż go w 2 minuty.',
            'Do not use the deposit address of an exchange: use a wallet whose keys you hold.' => 'Nie używaj adresu depozytowego giełdy: użyj portfela, do którego klucze masz Ty.',
            'Which wallet to choose' => 'Jaki portfel wybrać',
            'Advanced settings: API keys (for developers)' => 'Ustawienia zaawansowane: klucze API (dla programistów)',
            'These fields are filled in automatically when you connect. Paste keys by hand only if you manage them yourself.' => 'Te pola wypełniają się automatycznie po połączeniu. Wklejaj klucze ręcznie tylko wtedy, gdy zarządzasz nimi samodzielnie.',
            'Check connection' => 'Sprawdź połączenie',
            'The plugin contacts blokbay.com only when you press a button: this one checks the saved keys and shows the status.' => 'Wtyczka łączy się z blokbay.com tylko wtedy, gdy naciśniesz przycisk: ten przycisk sprawdza zapisane klucze i pokazuje status.',
            'Blokbay could not be reached, so the status cannot be shown. Try again in a minute.' => 'Nie udało się połączyć z Blokbay, więc nie można pokazać statusu. Spróbuj ponownie za minutę.',
        ],
    ];

    /**
     * @param string $base API address (https, or http://localhost for a local test server)
     * @param string $lang Language code of the administrator (it, it_IT, it-it...).
     * @param callable|null $transport function ($method, $url, array $headers, $body) returning array('code' => int, 'body' => string)
     */
    public function __construct($base = '', $lang = 'en', $transport = null)
    {
        $this->base = self::cleanBase($base);
        $this->lang = self::language($lang);
        $this->transport = $transport;
    }

    /**
     * API address: https only (http for localhost), default https://blokbay.com.
     *
     * @param string $base
     *
     * @return string
     */
    public static function cleanBase($base)
    {
        $base = rtrim(trim((string) $base), '/');
        $parts = $base !== '' ? parse_url($base) : false;
        if (!is_array($parts) || empty($parts['host']) || empty($parts['scheme'])) {
            return self::DEFAULT_BASE;
        }
        $local = in_array($parts['host'], ['localhost', '127.0.0.1'], true);
        if ('https' !== $parts['scheme'] && !('http' === $parts['scheme'] && $local)) {
            return self::DEFAULT_BASE;
        }

        return $base;
    }

    /**
     * @return string
     */
    public function base()
    {
        return $this->base;
    }

    /**
     * Key of the translation table for a language code, '' for English or a language without translations.
     *
     * @param string $code
     *
     * @return string
     */
    public static function language($code)
    {
        $code = strtolower(substr(preg_replace('/[^A-Za-z]/', '', (string) $code), 0, 2));
        foreach (array_keys(self::$i18n) as $key) {
            if (strtolower(substr($key, 0, 2)) === $code) {
                return $key;
            }
        }

        return '';
    }

    /**
     * Two-letter language sent to Blokbay (pages and emails in the language of the administrator).
     *
     * @return string
     */
    public function lang2()
    {
        return $this->lang !== '' ? substr($this->lang, 0, 2) : 'en';
    }

    /**
     * Translated text.
     *
     * @param string $text english text
     *
     * @return string
     */
    public function t($text)
    {
        if ($this->lang !== '' && isset(self::$i18n[$this->lang][$text]) && self::$i18n[$this->lang][$text] !== '') {
            return self::$i18n[$this->lang][$text];
        }

        return $text;
    }

    /**
     * Random hexadecimal string.
     *
     * @param int $bytes
     *
     * @return string
     */
    public static function random($bytes)
    {
        if (function_exists('random_bytes')) {
            return bin2hex(random_bytes($bytes));
        }

        return bin2hex(openssl_random_pseudo_bytes($bytes));
    }

    /**
     * New state and PKCE verifier, to keep in the session (or in the settings) until the administrator comes back.
     *
     * @return array state, verifier, time
     */
    public static function newState()
    {
        return ['state' => self::random(20), 'verifier' => self::random(32), 'time' => time()];
    }

    /**
     * Address of the Blokbay connect page.
     *
     * @param array $p site, return, webhook, platform, state, verifier
     *
     * @return string
     */
    public function connectUrl(array $p)
    {
        $query = [
            'site' => rtrim((string) $p['site'], '/'),
            'return' => (string) $p['return'],
            'webhook' => isset($p['webhook']) ? (string) $p['webhook'] : '',
            'platform' => (string) $p['platform'],
            'state' => (string) $p['state'],
            'code_challenge' => hash('sha256', (string) $p['verifier']),
            'lang' => $this->lang2(),
        ];

        return $this->base . '/connect?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * Checks the return from Blokbay. Result: 'ok', 'state' (expired, another browser, replay), 'cancelled' or 'failed'.
     *
     * @param array|null $saved state and verifier saved by the platform (delete them before calling this)
     * @param string $state
     * @param string $code
     * @param string $error
     *
     * @return string
     */
    public static function checkReturn($saved, $state, $code, $error = '')
    {
        $state = (string) $state;
        if (!is_array($saved) || empty($saved['state']) || empty($saved['verifier']) || $state === ''
            || !hash_equals((string) $saved['state'], $state)
            || (isset($saved['time']) && (int) $saved['time'] < time() - 1800)) {
            return 'state';
        }
        if ((string) $error !== '') {
            return 'cancelled';
        }
        if (!preg_match('/^[0-9a-f]{64}$/', (string) $code)) {
            return 'failed';
        }

        return 'ok';
    }

    /**
     * Server switch: array('connect' => bool, 'express' => bool). Both false when Blokbay cannot be reached.
     *
     * @return array
     */
    public function status()
    {
        $res = $this->send('GET', '/api/v1/connect/status', null, '');

        return ['connect' => !empty($res['connect']), 'express' => !empty($res['express'])];
    }

    /**
     * Exchanges the one-time code for the keys.
     *
     * @param string $code
     * @param string $verifier
     *
     * @return array keys (see keys()) or array('error' => ...)
     */
    public function token($code, $verifier)
    {
        return $this->keysOrError($this->send('POST', '/api/v1/connect/token', ['code' => (string) $code, 'code_verifier' => (string) $verifier], ''));
    }

    /**
     * Wallet-only start: new Blokbay account for this email, keys and webhook.
     *
     * @param array $p site, email, wallet, platform, webhook
     *
     * @return array keys (see keys()) or array('error' => wallet|email|account_exists|rate_limited|site|failed)
     */
    public function express(array $p)
    {
        $wallet = trim((string) $p['wallet']);
        $email = trim((string) $p['email']);
        if (!self::validWallet($wallet)) {
            return ['error' => 'wallet'];
        }
        if (!self::validEmail($email)) {
            return ['error' => 'email'];
        }
        $res = $this->keysOrError($this->send('POST', '/api/v1/connect/express', [
            'site' => rtrim((string) $p['site'], '/'),
            'email' => $email,
            'wallet' => $wallet,
            'platform' => (string) $p['platform'],
            'webhook' => isset($p['webhook']) ? (string) $p['webhook'] : '',
            'lang' => $this->lang2(),
        ], ''));
        if (isset($res['error']) && !in_array($res['error'], ['account_exists', 'rate_limited', 'wallet', 'email', 'site'], true)) {
            $res['error'] = 'failed';
        }

        return $res;
    }

    /**
     * Status of the account (GET /api/v1/account): yes/no flags, coins and dates only. '_code' is the HTTP status.
     *
     * @param string $secretKey
     *
     * @return array
     */
    public function account($secretKey)
    {
        return $this->send('GET', '/api/v1/account', null, (string) $secretKey);
    }

    /**
     * @param string $wallet
     *
     * @return bool
     */
    public static function validWallet($wallet)
    {
        return (bool) preg_match('/^0x[0-9a-fA-F]{40}$/', (string) $wallet);
    }

    /**
     * @param string $email
     *
     * @return bool
     */
    public static function validEmail($email)
    {
        return strlen((string) $email) <= 254 && false !== filter_var((string) $email, FILTER_VALIDATE_EMAIL);
    }

    /**
     * Keys of an answer of /connect/token or /connect/express, checked one by one.
     *
     * @param array $res
     *
     * @return array|null secret_key, public_key, webhook_secret, email
     */
    public static function keys(array $res)
    {
        $sk = isset($res['secret_key']) && is_string($res['secret_key']) ? $res['secret_key'] : '';
        $pk = isset($res['public_key']) && is_string($res['public_key']) ? $res['public_key'] : '';
        $wh = isset($res['webhook_secret']) && is_string($res['webhook_secret']) ? $res['webhook_secret'] : '';
        if (!preg_match('/^sk_live_[0-9a-f]{48}$/', $sk) || !preg_match('/^pk_live_[0-9a-f]{8,64}$/', $pk) || !preg_match('/^whsec_[0-9a-f]{16,128}$/', $wh)) {
            return null;
        }
        $email = isset($res['account']['email']) && is_string($res['account']['email']) && self::validEmail($res['account']['email']) ? $res['account']['email'] : '';

        return ['secret_key' => $sk, 'public_key' => $pk, 'webhook_secret' => $wh, 'email' => $email];
    }

    /**
     * Coins the account can receive, from an answer of account().
     *
     * @param array $acc
     *
     * @return array
     */
    public static function coins(array $acc)
    {
        $coins = [];
        if (isset($acc['coins']) && is_array($acc['coins'])) {
            foreach ($acc['coins'] as $coin) {
                if (is_string($coin) && in_array($coin, ['USDT', 'USDC', 'ETH', 'BTC', 'SOL'], true)) {
                    $coins[] = $coin;
                }
            }
        }

        return array_values(array_unique($coins));
    }

    /**
     * Replaces the default list of coins of a text ("USDT, USDC, ETH, BTC or SOL", also translated or with a comma) with the
     * coins the account can really receive. Texts without that list, and an empty or full list, leave the text unchanged.
     *
     * @param string $text
     * @param mixed $coins list of coins (anything else leaves the text unchanged)
     *
     * @return string
     */
    public static function onlyMyCoins($text, $coins)
    {
        $coins = is_array($coins) ? array_values(array_intersect(['USDT', 'USDC', 'ETH', 'BTC', 'SOL'], $coins)) : [];
        if (!$coins || 5 === count($coins)) {
            return (string) $text;
        }

        return (string) preg_replace('/USDT, USDC, ETH, BTC(?:, | \S{1,8} )SOL/u', implode(', ', $coins), (string) $text, 1);
    }

    /**
     * Notice for a result code: array(type, text) with type success, warning or error; null for an unknown code.
     *
     * @param string $result
     *
     * @return array|null
     */
    public function message($result)
    {
        $m = [
            'connected' => ['success', 'Your site is connected to Blokbay: the keys and the payment notifications are set up.'],
            'activated' => ['success', 'Crypto payments are active and go straight to your wallet. We created your Blokbay account: check your inbox to open your dashboard.'],
            'cancelled' => ['warning', 'The connection was cancelled. Nothing was changed.'],
            'state' => ['error', 'The connection could not be verified (it expired or was started in another browser). Click the button again.'],
            'failed' => ['error', 'Blokbay could not complete the connection. Try again in a minute, or paste your API keys in the advanced settings.'],
            'account_exists' => ['warning', 'This email already has a Blokbay account. Use "Connect with Blokbay" to connect this site to it.'],
            'rate_limited' => ['warning', 'Too many activations from here right now. Use "Connect with Blokbay" instead, or try again later.'],
            'wallet' => ['error', 'The wallet address is not valid: paste an EVM address (0x followed by 40 characters).'],
            'email' => ['error', 'Enter a valid email address.'],
            'site' => ['error', 'One-click activation needs a public https address for this site. Paste your API keys in the advanced settings instead.'],
        ];

        return isset($m[$result]) ? [$m[$result][0], $this->t($m[$result][1])] : null;
    }

    /**
     * Status panel (shown when keys are saved).
     *
     * @param array $acc answer of account()
     * @param int $webhookSeen unix time of the last signed event received by the plugin, 0 if none
     * @param string $siteHost host (and port) of this site, to compare with the webhook of the account
     * @param string $againUrl address of "Connect again" (start of flow A)
     *
     * @return string
     */
    public function statusPanel(array $acc, $webhookSeen, $siteHost, $againUrl)
    {
        $code = isset($acc['_code']) ? (int) $acc['_code'] : 0;
        $rows = '';
        if (200 !== $code || empty($acc['public_key'])) {
            if (401 === $code) {
                $rows .= $this->row('keys', false, $this->t('Blokbay does not accept the saved secret key (it was replaced or mistyped): payments cannot be created.'), $this->t('Connect again'), $againUrl);
            } else {
                $rows .= $this->row('keys', false, $this->t('Blokbay could not be reached right now, so the status cannot be shown. Reload this page in a minute.'));
            }

            return $this->panel($rows, false);
        }
        $rows .= $this->row('keys', true, $this->t('Connected: the API keys are valid.'));
        $coins = self::coins($acc);
        if (!empty($acc['can_receive']) && $coins) {
            $rows .= $this->row('wallet', true, sprintf($this->t('Wallet set: your customers can pay with %s.'), implode(', ', $coins)));
        } else {
            $rows .= $this->row('wallet', false, $this->t('No wallet address yet: customers cannot pay until you add the address where you want to be paid.'), $this->t('Add your wallet'), $this->base . '/dashboard/settings');
        }
        $whHost = isset($acc['webhook']['host']) && is_string($acc['webhook']['host']) ? $acc['webhook']['host'] : '';
        if (empty($acc['webhook']['set'])) {
            $rows .= $this->row('webhook', false, $this->t('Payment notifications are not set up: Blokbay does not know the address of this site, so payments are confirmed only when the customer comes back.'), $this->t('Connect again'), $againUrl);
        } elseif ($whHost !== '' && strtolower($whHost) !== strtolower((string) $siteHost)) {
            $rows .= $this->row('webhook', false, sprintf($this->t('Payment notifications go to another site (%s), not to this site.'), $whHost), $this->t('Connect again'), $againUrl);
        } elseif ((int) $webhookSeen > 0) {
            $rows .= $this->row('webhook', true, sprintf($this->t('Payment notifications work: last event received on %s.'), gmdate('Y-m-d H:i', (int) $webhookSeen) . ' UTC'));
        } else {
            $rows .= $this->row('webhook', false, $this->t('No payment notification has reached this site yet. Send a test event from your Blokbay dashboard and reload this page.'), $this->t('Send a test event'), $this->base . '/dashboard/gateway#webhook');
        }
        $last = isset($acc['last_paid_payment']) && is_array($acc['last_paid_payment']) ? $acc['last_paid_payment'] : [];
        $amount = isset($last['amount']) && is_scalar($last['amount']) && preg_match('/^\d{1,12}(\.\d{1,8})?$/', (string) $last['amount']) ? (string) $last['amount'] : '';
        $currency = isset($last['currency']) && is_string($last['currency']) && preg_match('/^[A-Z]{3,5}$/', $last['currency']) ? $last['currency'] : '';
        $when = isset($last['paid_at']) && is_string($last['paid_at']) ? strtotime($last['paid_at']) : 0;
        if ($amount !== '' && $currency !== '' && $when) {
            $rows .= $this->row('payment', true, sprintf($this->t('Last payment received: %1$s %2$s on %3$s.'), $amount, $currency, gmdate('Y-m-d H:i', $when) . ' UTC'));
        } else {
            $rows .= $this->row('payment', false, $this->t('No payment received yet. Make a real test payment of 1 USD and watch it arrive in your wallet.'));
        }

        return $this->panel($rows, true);
    }

    /**
     * "Connect with Blokbay" box: button, wallet-only form, help for who has no wallet; or the connected account.
     *
     * @param bool $connected keys are saved
     * @param string $email email of the connected Blokbay account ('' if unknown)
     * @param array $status answer of status()
     * @param string $startUrl address that starts flow A on this site
     * @param array $express action (form address), fields (hidden fields, already escaped HTML), email (default email)
     * @param string $result result code to show as a notice ('' for none)
     *
     * @return string '' when the server has the connection switched off
     */
    public function box($connected, $email, array $status, $startUrl, array $express, $result = '')
    {
        if (empty($status['connect'])) {
            return '';
        }
        $html = '<div id="blokbay-connect-box" style="background:#fff;border:1px solid #c3c4c7;border-left:4px solid #b8935a;padding:16px 20px;max-width:760px;margin:0 0 16px">';
        $notice = $result !== '' ? $this->message($result) : null;
        if ($notice) {
            $color = 'success' === $notice[0] ? '#00a32a' : ('warning' === $notice[0] ? '#dba617' : '#d63638');
            $html .= '<div id="blokbay-connect-result" data-result="' . self::e($result) . '" role="status" style="border-left:4px solid ' . $color . ';background:#f6f7f7;padding:8px 12px;margin:0 0 14px"><p style="margin:0">' . self::e($notice[1]) . '</p></div>';
        }
        $button = '<a class="btn btn-primary button action-primary" id="blokbay-connect-button" href="' . self::e($startUrl) . '" style="display:inline-block;background:#1d2327;color:#fff;border-radius:4px;padding:10px 18px;text-decoration:none;font-weight:600">' . self::e($this->t('Connect with Blokbay')) . '</a>';
        if ($connected) {
            $html .= '<h3 style="margin:0 0 6px">' . self::e($this->t('Connected to Blokbay')) . '</h3>';
            if ($email !== '') {
                $html .= '<p id="blokbay-connect-account">' . self::e(sprintf($this->t('Blokbay account: %s'), $email)) . '</p>';
            }
            $html .= '<p><a class="btn btn-default button" href="' . self::e($this->base . '/dashboard/gateway') . '" target="_blank" rel="noopener noreferrer">' . self::e($this->t('Open the Blokbay dashboard')) . '</a> ';
            $html .= '<a class="btn btn-default button" id="blokbay-reconnect-button" href="' . self::e($startUrl) . '">' . self::e($this->t('Connect again')) . '</a></p>';

            return $html . '</div>';
        }
        $html .= '<h3 style="margin:0 0 6px">' . self::e($this->t('Connect with Blokbay in one click')) . '</h3>';
        $html .= '<p>' . self::e($this->t('Sign in to Blokbay (or create your account), confirm the wallet where you want to be paid and come back here: the keys and the payment notifications are set up for you. Nothing to copy.')) . '</p>';
        $html .= '<p>' . $button . '</p>';
        if (!empty($status['express'])) {
            $html .= '<hr style="margin:18px 0"><h3 style="margin:0 0 6px">' . self::e($this->t('Or start with just a wallet')) . '</h3>';
            $html .= '<p>' . self::e($this->t('Enter the wallet address where you want to be paid and your email. Payments work right away and go straight to that wallet; we create your Blokbay account and email you the link to your dashboard.')) . '</p>';
            $html .= '<form id="blokbay-express-form" method="post" action="' . self::e($express['action']) . '">' . (isset($express['fields']) ? $express['fields'] : '');
            $html .= '<p><label for="blokbay-express-wallet"><strong>' . self::e($this->t('Wallet address (EVM: Ethereum, Polygon, BNB Chain, Base, Arbitrum)')) . '</strong></label><br>';
            $html .= '<input type="text" class="form-control" id="blokbay-express-wallet" name="blokbay_wallet" placeholder="0x..." maxlength="42" pattern="0x[0-9a-fA-F]{40}" autocomplete="off" spellcheck="false" style="width:100%;max-width:420px"></p>';
            $html .= '<p><label for="blokbay-express-email"><strong>' . self::e($this->t('Email')) . '</strong></label><br>';
            $html .= '<input type="email" class="form-control" id="blokbay-express-email" name="blokbay_email" value="' . self::e(isset($express['email']) ? $express['email'] : '') . '" autocomplete="email" style="width:100%;max-width:420px"></p>';
            $html .= '<p><button type="submit" class="btn btn-default button" id="blokbay-express-button">' . self::e($this->t('Activate')) . '</button></p></form>';
            $html .= '<p style="color:#646970">' . self::e($this->t('Only the public address: Blokbay never asks for private keys or recovery phrases. Already have a Blokbay account? Use "Connect with Blokbay".')) . '</p>';
        }
        $html .= '<p style="color:#646970" id="blokbay-no-wallet"><strong>' . self::e($this->t('No wallet yet? Create one in 2 minutes.')) . '</strong> ' . self::e($this->t('Do not use the deposit address of an exchange: use a wallet whose keys you hold.')) . ' <a href="' . self::e(self::WALLET_GUIDE) . '" target="_blank" rel="noopener noreferrer">' . self::e($this->t('Which wallet to choose')) . '</a></p>';

        return $html . '</div>';
    }

    /**
     * Title and note of the manual keys section.
     *
     * @return array title, note
     */
    public function advanced()
    {
        return [$this->t('Advanced settings: API keys (for developers)'), $this->t('These fields are filled in automatically when you connect. Paste keys by hand only if you manage them yourself.')];
    }

    /**
     * HTML escaping.
     *
     * @param string $s
     *
     * @return string
     */
    public static function e($s)
    {
        return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
    }

    /**
     * One line of the status panel.
     *
     * @param string $id
     * @param bool $ok
     * @param string $text
     * @param string $label
     * @param string $url
     *
     * @return string
     */
    private function row($id, $ok, $text, $label = '', $url = '')
    {
        $html = '<li id="blokbay-status-' . self::e($id) . '" data-ok="' . ($ok ? '1' : '0') . '" style="display:flex;gap:10px;align-items:flex-start;margin:0;padding:8px 0;border-top:1px solid #f0f0f1;list-style:none">';
        $html .= '<span aria-hidden="true" style="flex:none;width:12px;height:12px;border-radius:50%;margin-top:4px;background:' . ($ok ? '#00a32a' : '#d63638') . '"></span>';
        $html .= '<span>' . self::e($text);
        if ($label !== '' && $url !== '') {
            $external = 0 === strpos($url, $this->base);
            $html .= ' <a href="' . self::e($url) . '"' . ($external ? ' target="_blank" rel="noopener noreferrer"' : '') . '>' . self::e($label) . '</a>';
        }

        return $html . '</span></li>';
    }

    /**
     * Status panel around its lines.
     *
     * @param string $rows
     * @param bool $button
     *
     * @return string
     */
    private function panel($rows, $button)
    {
        $html = '<div id="blokbay-status" style="background:#fff;border:1px solid #c3c4c7;padding:14px 20px;max-width:760px;margin:0 0 14px"><h3 style="margin:0 0 8px">' . self::e($this->t('Status')) . '</h3><ul style="margin:0;padding:0">' . $rows . '</ul>';
        if ($button) {
            $html .= '<p style="margin:12px 0 0"><a class="btn btn-default button" id="blokbay-test-payment" href="' . self::e($this->base . '/dashboard/gateway#first-pay') . '" target="_blank" rel="noopener noreferrer">' . self::e($this->t('Make a 1 USD test payment')) . '</a></p>';
        }

        return $html . '</div>';
    }

    /**
     * Checked keys, or the error code of the answer.
     *
     * @param array $res
     *
     * @return array
     */
    private function keysOrError(array $res)
    {
        $keys = self::keys($res);
        if ($keys) {
            return $keys;
        }
        $error = isset($res['error']) && is_string($res['error']) ? preg_replace('/[^a-z_]/', '', strtolower($res['error'])) : '';

        return ['error' => $error !== '' ? $error : 'failed'];
    }

    /**
     * JSON request to Blokbay; '_code' is the HTTP status (0 when Blokbay cannot be reached).
     *
     * @param string $method
     * @param string $path
     * @param array|null $data
     * @param string $secretKey
     *
     * @return array
     */
    private function send($method, $path, $data, $secretKey)
    {
        $headers = ['Accept' => 'application/json'];
        if ($secretKey !== '') {
            $headers['Authorization'] = 'Bearer ' . $secretKey;
        }
        $body = null;
        if (null !== $data) {
            $headers['Content-Type'] = 'application/json';
            $body = json_encode($data);
        }
        $res = $this->transport
            ? call_user_func($this->transport, $method, $this->base . $path, $headers, $body)
            : self::curl($method, $this->base . $path, $headers, $body);
        $json = json_decode(isset($res['body']) ? (string) $res['body'] : '', true);
        if (!is_array($json)) {
            $json = ['error' => isset($res['code']) && (int) $res['code'] > 0 ? 'bad_response' : 'unreachable'];
        }
        $json['_code'] = isset($res['code']) ? (int) $res['code'] : 0;

        return $json;
    }

    /**
     * Default transport (the platform can pass its own HTTP client instead).
     *
     * @param string $method
     * @param string $url
     * @param array $headers
     * @param string|null $body
     *
     * @return array
     */
    private static function curl($method, $url, array $headers, $body)
    {
        $lines = [];
        foreach ($headers as $name => $value) {
            $lines[] = $name . ': ' . $value;
        }
        $c = curl_init($url);
        curl_setopt_array($c, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $lines,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_FOLLOWLOCATION => false,
        ]);
        if (null !== $body) {
            curl_setopt($c, CURLOPT_POSTFIELDS, $body);
        }
        $out = curl_exec($c);
        $code = (int) curl_getinfo($c, CURLINFO_HTTP_CODE);
        curl_close($c);

        return ['code' => $code, 'body' => false === $out ? '' : (string) $out];
    }

    /**
     * "Connect with Blokbay" box for platforms whose payment module has no server-side admin action (WHMCS, Blesta, FOSSBilling).
     *
     * Everything runs in the administrator's browser, on the settings page of the gateway: random state and PKCE verifier kept in
     * sessionStorage of this tab (never sent), SHA-256 challenge to https://blokbay.com/connect, return on this same page with code
     * and state (state checked and deleted before use, 30 minutes), code exchanged with POST /api/v1/connect/token (Blokbay answers
     * only to the exact origin of this site, for these platforms), then the keys are written into the platform's own settings form
     * and the form is submitted: the platform saves them exactly as if they had been pasted (encryption and CSRF token included).
     * The wallet-only start posts email and wallet to /api/v1/connect/express the same way. The keys are never printed in the page.
     *
     * @param array $p platform; fields (secret_key, webhook_secret, public_key, api_url => name of the form field); site (address
     *                 of the site, or '' = origin of the webhook); webhook (address) or webhook_selector (CSS selector of an element
     *                 holding it); connected (true/false, or null = detected from the form); email (default email); note (HTML
     *                 shown under the box, already escaped)
     *
     * @return string
     */
    public function browserBox(array $p)
    {
        $config = [
            'platform' => (string) $p['platform'],
            'base' => $this->base,
            'lang' => $this->lang2(),
            'fields' => $p['fields'],
            'site' => isset($p['site']) ? (string) $p['site'] : '',
            'webhook' => isset($p['webhook']) ? (string) $p['webhook'] : '',
            'webhookSel' => isset($p['webhook_selector']) ? (string) $p['webhook_selector'] : '',
            'connected' => array_key_exists('connected', $p) ? $p['connected'] : null,
        ];
        $codes = ['connected', 'activated', 'cancelled', 'state', 'failed', 'account_exists', 'rate_limited', 'wallet', 'email', 'site'];
        $texts = [];
        foreach ($codes as $code) {
            $texts[$code] = $this->message($code);
        }
        $json = static function ($v) {
            return self::e(json_encode($v, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT));
        };
        $btn = 'display:inline-block;border-radius:4px;padding:8px 16px;text-decoration:none;font-weight:600;cursor:pointer;';
        $html = '<div id="blokbay-connect-box" data-config="' . $json($config) . '" data-texts="' . $json($texts) . '" style="display:none;background:#fff;border:1px solid #c3c4c7;border-left:4px solid #b8935a;padding:16px 20px;max-width:760px;margin:0 0 16px;text-align:left;color:#1d2327">';
        $html .= '<div id="blokbay-connect-result" role="status" style="display:none;border-left:4px solid #dba617;background:#f6f7f7;padding:8px 12px;margin:0 0 14px"><p style="margin:0"></p></div>';
        $html .= '<div id="blokbay-connected" style="display:none"><h3 style="margin:0 0 6px">' . self::e($this->t('Connected to Blokbay')) . '</h3>';
        $html .= '<p><a class="btn btn-default button" href="' . self::e($this->base . '/dashboard/gateway') . '" target="_blank" rel="noopener noreferrer" style="' . $btn . 'border:1px solid #c3c4c7;color:#1d2327">' . self::e($this->t('Open the Blokbay dashboard')) . '</a> ';
        $html .= '<button type="button" class="btn btn-default button" id="blokbay-reconnect-button" style="' . $btn . 'border:1px solid #c3c4c7;background:#f6f7f7;color:#1d2327">' . self::e($this->t('Connect again')) . '</button></p></div>';
        $html .= '<div id="blokbay-connect-start"><h3 style="margin:0 0 6px">' . self::e($this->t('Connect with Blokbay in one click')) . '</h3>';
        $html .= '<p>' . self::e($this->t('Sign in to Blokbay (or create your account), confirm the wallet where you want to be paid and come back here: the keys and the payment notifications are set up for you. Nothing to copy.')) . '</p>';
        $html .= '<p><button type="button" class="btn btn-primary button button-primary" id="blokbay-connect-button" style="' . $btn . 'border:0;background:#1d2327;color:#fff">' . self::e($this->t('Connect with Blokbay')) . '</button></p>';
        $html .= '<div id="blokbay-express"><hr style="margin:18px 0"><h3 style="margin:0 0 6px">' . self::e($this->t('Or start with just a wallet')) . '</h3>';
        $html .= '<p>' . self::e($this->t('Enter the wallet address where you want to be paid and your email. Payments work right away and go straight to that wallet; we create your Blokbay account and email you the link to your dashboard.')) . '</p>';
        // No name attributes: these two fields are never posted with the platform's form.
        $html .= '<p><label for="blokbay-express-wallet"><strong>' . self::e($this->t('Wallet address (EVM: Ethereum, Polygon, BNB Chain, Base, Arbitrum)')) . '</strong></label><br>';
        $html .= '<input type="text" class="form-control" id="blokbay-express-wallet" placeholder="0x..." maxlength="42" autocomplete="off" spellcheck="false" style="width:100%;max-width:420px"></p>';
        $html .= '<p><label for="blokbay-express-email"><strong>' . self::e($this->t('Email')) . '</strong></label><br>';
        $html .= '<input type="email" class="form-control" id="blokbay-express-email" value="' . self::e(isset($p['email']) ? $p['email'] : '') . '" autocomplete="email" style="width:100%;max-width:420px"></p>';
        $html .= '<p><button type="button" class="btn btn-default button" id="blokbay-express-button" style="' . $btn . 'border:1px solid #c3c4c7;background:#f6f7f7;color:#1d2327">' . self::e($this->t('Activate')) . '</button></p>';
        $html .= '<p style="color:#646970">' . self::e($this->t('Only the public address: Blokbay never asks for private keys or recovery phrases. Already have a Blokbay account? Use "Connect with Blokbay".')) . '</p></div>';
        $html .= '<p style="color:#646970" id="blokbay-no-wallet"><strong>' . self::e($this->t('No wallet yet? Create one in 2 minutes.')) . '</strong> ' . self::e($this->t('Do not use the deposit address of an exchange: use a wallet whose keys you hold.')) . ' <a href="' . self::e(self::WALLET_GUIDE) . '" target="_blank" rel="noopener noreferrer">' . self::e($this->t('Which wallet to choose')) . '</a></p></div>';
        $advanced = $this->advanced();
        $html .= '<p style="margin:12px 0 0;color:#646970"><strong>' . self::e($advanced[0]) . '</strong><br>' . self::e($advanced[1]) . '</p>';
        if (!empty($p['note'])) {
            $html .= '<div style="margin:12px 0 0">' . $p['note'] . '</div>';
        }

        return $html . '</div><script>' . self::browserScript() . '</script>';
    }

    /**
     * Script of the box (static: the settings come from the data attributes).
     *
     * @return string
     */
    public static function browserScript()
    {
        return <<<'JS'
(function boot() {
  // The box can come before the settings form in the page (FOSSBilling): start when the whole page is parsed.
  if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', boot); return; }
  var box = document.getElementById('blokbay-connect-box');
  if (!box || box.getAttribute('data-ready') || !window.fetch || !window.crypto || !crypto.subtle) { return; }
  box.setAttribute('data-ready', '1');
  var C = JSON.parse(box.getAttribute('data-config')), T = JSON.parse(box.getAttribute('data-texts')), KEY = 'blokbay_connect_' + C.platform;
  function $(id) { return document.getElementById(id); }
  function field(name) {
    var all = document.querySelectorAll('input,textarea'), i, n;
    for (i = 0; i < all.length; i++) {
      n = all[i].name || '';
      if (n && (n === name || n.slice(-(name.length + 2)) === '[' + name + ']')) { return all[i]; }
    }
    return null;
  }
  function base() {
    var f = C.fields.api_url ? field(C.fields.api_url) : null, v = f ? String(f.value || '').trim().replace(/\/+$/, '') : '';
    if (/^https:\/\/[^\/?#\s]+$/.test(v) || /^http:\/\/(localhost|127\.0\.0\.1)(:\d+)?$/.test(v)) { return v; }
    return C.base;
  }
  function note(code) {
    var m = T[code] || T.failed, el = $('blokbay-connect-result');
    el.setAttribute('data-result', T[code] ? code : 'failed');
    el.style.borderLeftColor = m[0] === 'success' ? '#00a32a' : (m[0] === 'warning' ? '#dba617' : '#d63638');
    el.firstChild.textContent = m[1];
    el.style.display = '';
    box.style.display = '';
  }
  function hex(buf) { var a = new Uint8Array(buf), s = '', i; for (i = 0; i < a.length; i++) { s += ('0' + a[i].toString(16)).slice(-2); } return s; }
  function rnd(n) { var a = new Uint8Array(n); crypto.getRandomValues(a); return hex(a); }
  function webhook() {
    if (C.webhook) { return C.webhook; }
    var el = C.webhookSel ? document.querySelector(C.webhookSel) : null;
    return el ? String(el.value || el.textContent || '').trim() : '';
  }
  function site() {
    if (C.site) { return C.site.replace(/\/+$/, ''); }
    try { return new URL(webhook()).origin; } catch (e) { return ''; }
  }
  function sameOrigin() { try { return new URL(site()).origin === location.origin && new URL(webhook()).origin === location.origin; } catch (e) { return false; } }
  function back() { var u = new URL(location.href); ['code', 'state', 'error'].forEach(function (k) { u.searchParams.delete(k); }); u.hash = ''; return u.href; }
  function post(path, body) {
    return fetch(base() + path, { method: 'POST', headers: { 'content-type': 'text/plain' }, body: JSON.stringify(body), credentials: 'omit', referrerPolicy: 'no-referrer' })
      .then(function (r) { return r.json().catch(function () { return {}; }); }, function () { return { error: 'failed' }; });
  }
  function save(k, code) {
    if (!/^sk_live_[0-9a-f]{48}$/.test(k.secret_key || '') || !/^whsec_[0-9a-f]{16,128}$/.test(k.webhook_secret || '') || !/^pk_live_[0-9a-f]{8,64}$/.test(k.public_key || '')) {
      var e = String(k.error || ''); note(e === 'webhook' ? 'site' : e); return;
    }
    var sk = field(C.fields.secret_key), wh = field(C.fields.webhook_secret), pk = C.fields.public_key ? field(C.fields.public_key) : null;
    if (!sk || !wh || !sk.form) { note('failed'); return; }
    sk.value = k.secret_key; wh.value = k.webhook_secret; if (pk) { pk.value = k.public_key; }
    [sk, wh, pk].forEach(function (f) { if (f) { f.dispatchEvent(new Event('input', { bubbles: true })); f.dispatchEvent(new Event('change', { bubbles: true })); } });
    note(code);
    $('blokbay-connect-start').style.display = 'none';
    var form = sk.form, btn = form.querySelector('button[type=submit],input[type=submit]');
    box.setAttribute('data-saving', '1');
    if (form.requestSubmit) { form.requestSubmit(btn || undefined); } else if (btn) { btn.click(); } else { form.submit(); }
  }
  function start(e) {
    e.preventDefault();
    if (!sameOrigin()) { note('site'); return; }
    var st = { s: rnd(20), v: rnd(32), t: Date.now() };
    try { sessionStorage.setItem(KEY, JSON.stringify(st)); } catch (x) { note('failed'); return; }
    crypto.subtle.digest('SHA-256', new TextEncoder().encode(st.v)).then(function (d) {
      var q = new URLSearchParams({ site: site(), 'return': back(), webhook: webhook(), platform: C.platform, state: st.s, code_challenge: hex(d), lang: C.lang });
      location.href = base() + '/connect?' + q.toString();
    });
  }
  $('blokbay-connect-button').addEventListener('click', start);
  $('blokbay-reconnect-button').addEventListener('click', start);
  $('blokbay-express-button').addEventListener('click', function (e) {
    e.preventDefault();
    var w = $('blokbay-express-wallet').value.trim(), m = $('blokbay-express-email').value.trim();
    if (!/^0x[0-9a-fA-F]{40}$/.test(w)) { note('wallet'); return; }
    if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(m) || m.length > 254) { note('email'); return; }
    if (!sameOrigin()) { note('site'); return; }
    post('/api/v1/connect/express', { site: site(), email: m, wallet: w, platform: C.platform, webhook: webhook(), lang: C.lang }).then(function (k) { save(k, 'activated'); });
  });
  var connected = C.connected;
  if (connected === null) {
    var sk = field(C.fields.secret_key), lab = sk && sk.id ? document.querySelector('label[for="' + sk.id + '"] .badge') : null;
    connected = !!(sk && (String(sk.value || '') !== '' || lab));
  }
  if (connected) { $('blokbay-connected').style.display = ''; $('blokbay-connect-start').style.display = 'none'; }
  // Return from Blokbay on this page: ?code=...&state=... (or error=...).
  var u = new URL(location.href), state = u.searchParams.get('state'), code = u.searchParams.get('code') || '', err = u.searchParams.get('error') || '';
  if (state && (code || err)) {
    var saved = null;
    try { saved = JSON.parse(sessionStorage.getItem(KEY) || 'null'); sessionStorage.removeItem(KEY); } catch (x) { saved = null; }
    try { history.replaceState(null, '', back()); } catch (x) { /* old browser */ }
    if (!saved || typeof saved.s !== 'string' || saved.s !== state || !saved.v || Date.now() - Number(saved.t) > 1800000) { note('state'); }
    else if (err) { note('cancelled'); }
    else if (!/^[0-9a-f]{64}$/.test(code)) { note('failed'); }
    else { post('/api/v1/connect/token', { code: code, code_verifier: saved.v }).then(function (k) { save(k, 'connected'); }); }
  }
  fetch(base() + '/api/v1/connect/status', { credentials: 'omit' }).then(function (r) { return r.json(); }).then(function (s) {
    if (!s || !s.connect) { if (!box.getAttribute('data-saving') && !$('blokbay-connect-result').getAttribute('data-result')) { box.style.display = 'none'; } return; }
    if (!s.express) { $('blokbay-express').style.display = 'none'; }
    box.style.display = '';
  }, function () { /* Blokbay not reachable: keep the manual keys only */ });
})();
JS;
    }
}
}

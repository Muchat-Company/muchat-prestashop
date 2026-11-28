# Changelog

## 1.2.1 — 2026-11-28

- Built-in support for Prestayar SmartLogin (ورودیار, `psy_smartlogin`). When it is active, the customer's mobile number comes from SmartLogin; a number confirmed by SMS (`mobile_valid`) is sent as verified. SmartLogin can also be chosen explicitly as the mobile source.
- The default mobile source is now **Automatic**: SmartLogin when installed, then the latest billing address.

## 1.2.0 — 2026-11-28

- Back office menu entry **Sell → Muchat** that opens the settings page. Added on install and on upgrade, removed on uninstall.
- Settings page rebuilt with PrestaShop admin components: panels, Yes/No switches, help text and footer Save buttons. Works in RTL and on 8.2 and 9.2.
- Connection panel shows the connected agent, the store address, a link to the agent in the Muchat dashboard, and a readable connection check with a hint for each failing item.
- A connection check runs automatically right after connecting.
- One switch for signed-in customers, like WordPress: recognizing a customer also shares their ID, name, email and mobile number. Shops that turned sharing off in 1.1 keep that until the panel is saved again.
- Every save redirects back with a confirmation message. Invalid path patterns keep the typed text and name the line.
- Disconnect asks for confirmation. Uninstall asks for confirmation and revokes the connection in Muchat.
- Copyright headers on all module files, smaller logo, complete Persian translations.

## 1.1.2

- Uninstall revokes the connection in Muchat first.
- The connect request always sends the public HTTPS address when SSL is enabled.
- Clear error when installing on PrestaShop 9.0 or 9.1.
- `index.php` in every module folder; PHPStan (level 5) clean against 8.2 and 9.2 cores.

![MiraQlum Operator Extra, a MiraQlum Operator ingyenes kiegészítője](assets/miraqlum-operator-extra-cover.png)

# MiraQlum Operator Extra

[English guide](README.md)

A MiraQlum Operator Extra a [MiraQlum Operator](https://wordpress.org/plugins/miraqlum-operator/) ingyenes kiegészítője. A már csatlakoztatott AI-ra bízhatod bővítményeid és sablonjaid karbantartását, valamint kódok és külső szolgáltatások beillesztését. A WordPressben választod ki az engedélyezett feladatokat, utána a megszokott AI-beszélgetésben folytathatod a munkát.

**[Az 1.1.2-es telepítő ZIP letöltése](https://github.com/miraqlum/miraqlum-operator-extra/releases/download/v1.1.2/miraqlum-operator-extra-1.1.2.zip)** · [Legújabb kiadás](https://github.com/miraqlum/miraqlum-operator-extra/releases/latest) · [A MiraQlum Operator weboldala](https://operator.miraqlum.com/)

## Mit kérhetek az AI-tól?

- **Bővítmények és sablonok kezelése.** Kérheted az elérhető frissítések telepítését, új bővítmény vagy sablon hozzáadását a WordPress hivatalos gyűjteményéből, egy telepített elem bekapcsolását vagy a már nem használtak eltávolítását. Az adott feladathoz a WordPress-fiókodnak is megfelelő jogosultsággal kell rendelkeznie.
- **Kódok és külső szolgáltatások beillesztése.** Kérhetsz például webhely-ellenőrző kódot, mérőpixelt vagy chatablakot. Ha van megfelelő bővítmény, az AI megvizsgálhatja a meglévő kódokat, elhelyezheti vagy módosíthatja a jóváhagyott kódrészletet, később pedig kikapcsolhatja vagy eltávolíthatja. Az elérhető helyek a bővítménytől és a sablontól függenek. Csak megbízható JavaScript-kódot hagyj jóvá, mert az a látogatóid böngészőjében fut.

## Telepítés

Az Extrához önálló WordPress-telepítés, legalább WordPress 6.9 és PHP 8.1 szükséges. Először kapcsold be a [MiraQlum Operatort](https://wordpress.org/plugins/miraqlum-operator/), és csatlakoztasd a webhelyet. Az Extra a meglévő WordPress MCP-kapcsolatot használja, akkor is, ha a ChatGPT-ben vagy a Claude-ban dolgozol.

1. Töltsd le a fenti hivatkozásról a **miraqlum-operator-extra-1.1.2.zip** telepítőt.
2. A WordPressben nyisd meg a **Bővítmények → Új hozzáadása → Bővítmény feltöltése** menüpontot. Válaszd ki a ZIP-et, telepítsd, majd kattints a **Bekapcsolás** gombra.
3. Az Extra oldalán jelöld be a kívánt feladatokat, majd kattints az **Engedélyek mentése** gombra. Az oldalt később a **MiraQlum → Extra** menüpontban vagy a Bővítmények listájában az Extra **Beállítások** hivatkozásával éred el.
4. Folytasd a meglévő AI-beszélgetésben. Add meg a feladatot, és nézd át a javasolt változtatást, amikor az AI jóváhagyást kér.

## Gyakori kérdések

**Minden feladathoz szükséges az Extra?**  
Az alapplugin az eddig támogatott feladatokhoz önmagában is elég. Az Extrát akkor érdemes hozzáadni, ha valamelyik további feladatra van szükséged. A kiegészítő ingyenes, a meglévő MiraQlum-csomagod használati feltételei továbbra is érvényesek.

**Mi történik, ha még nincs megfelelő bővítmény a kódomhoz?**  
Mondd el az AI-nak, mit szeretnél. Ellenőrizheti, mit támogat már a webhely, és jelezheti, mire van még szükség. A konkrét elhelyezés a sablontól, a bővítmény beállításaitól és az engedélyektől függ. A mérést és a látogatói hozzájárulás szerinti betöltést a ténylegesen használt szolgáltatással ellenőrizd.

**Hogyan frissíthetem az Extrát?**  
A WordPress a hivatalos GitHub-tároló stabil kiadásait figyeli. Az elérhető frissítést a **Bővítmények** oldalon találod. Ha a WordPress felajánlja, ott a bővítmény automatikus frissítését is bekapcsolhatod.

**Hogyan vonhatom vissza az engedélyt?**  
Vedd ki a pipát, és ments újra, vagy kapcsold ki az Extrát. A korábban frissített bővítmények, a telepített sablonok és a más bővítménnyel tárolt kódok a webhelyen maradnak. A kódot tároló bővítmény eltávolítása a saját tartalmára és működésére hatással lehet.

[Változásnapló](CHANGELOG.md) · [Hivatalos GitHub-tároló](https://github.com/miraqlum/miraqlum-operator-extra) · [Az Operator bemutatása és beállítása](https://operator.miraqlum.com/)

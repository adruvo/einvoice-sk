#!/bin/sh
# Compares the built-in validation with the official rules. Needs Java, curl and unzip.
set -e
here=$(cd "$(dirname "$0")" && pwd)
work=$(mktemp -d)
cd "$work"
maven=https://repo1.maven.org/maven2
curl -sfL $maven/net/sf/saxon/Saxon-HE/12.5/Saxon-HE-12.5.jar -o saxon.jar
curl -sfL $maven/org/xmlresolver/xmlresolver/5.2.2/xmlresolver-5.2.2.jar -o xmlresolver.jar
curl -sfL $maven/name/dmaus/schxslt/schxslt/1.10.1/schxslt-1.10.1.jar -o schxslt.jar
unzip -q schxslt.jar 'xslt/*'
php "$here/corpus.php" "$work"
for set in CEN PEPPOL; do
    curl -sfL "https://raw.githubusercontent.com/OpenPEPPOL/peppol-bis-invoice-3/3.1.0/rules/sch/$set-EN16931-UBL.sch" -o $set.sch
    java -cp saxon.jar:xmlresolver.jar net.sf.saxon.Transform -s:$set.sch -xsl:xslt/2.0/pipeline-for-svrl.xsl -o:$set.xsl
    mkdir out-$set
    java -cp saxon.jar:xmlresolver.jar net.sf.saxon.Transform -s:in -xsl:$set.xsl -o:out-$set
done
php "$here/compare.php" "$work"
curl -sfL https://docs.peppol.eu/poacc/self-billing/3.0/2026-Q4/files/PEPPOL-EN16931-UBL-SB.sch -o SB.sch
php "$here/slovak.php" CEN.sch PEPPOL.sch SB.sch
if [ -n "$PEPPOL_RULES" ]; then
    php "$here/official.php" "$work" "$PEPPOL_RULES"
fi

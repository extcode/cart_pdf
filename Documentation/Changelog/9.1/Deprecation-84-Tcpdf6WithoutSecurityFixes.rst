.. include:: ../../Includes.rst.txt

=================================================
Deprecation: #84 - tcpdf 6 without security fixes
=================================================

See `Issue #84 <https://github.com/extcode/cart_pdf/issues/84>`__

Description
===========

cart_pdf 9.x renders the documents with ``tecnickcom/tcpdf`` 6. tcpdf 6 is
affected by `GHSA-w76r-cf73-c2vx
<https://github.com/tecnickcom/TCPDF/security/advisories/GHSA-w76r-cf73-c2vx>`__
(PKSA-2q83-1815-s24b): it follows HTTP redirects to arbitrary hosts when it
loads remote resources like images, SVG or CSS. The 6.x series is unmaintained
and gets no fix. Composer blocks the installation of tcpdf 6 by default
because of this advisory.

Impact
======

cart_pdf 9.x is deprecated. cart_pdf 10.0 (TYPO3 v13) and 11.0 (TYPO3 v14)
switch to ``tecnickcom/tc-lib-pdf``, the maintained successor of tcpdf.
This is a breaking change: the class ``TcpdfWrapper`` is removed, the HTML
rendering differs, and the fonts are no longer part of the PDF library but
have to be provided by the project.

Affected Installations
======================

All installations of cart_pdf 9.x.

Migration
=========

Until the update to the new major version, ignore the advisory in the root
``composer.json`` of the project, otherwise Composer refuses to install or
update tcpdf 6:

.. code-block:: json
   :caption: composer.json

   {
       "config": {
           "audit": {
               "ignore": {
                   "PKSA-2q83-1815-s24b": "cart_pdf 9.x depends on tcpdf 6"
               }
           }
       }
   }

The advisory affects remote resources only. Do not pass URLs controlled by
customers or editors to the templates, e.g. with ``f:format.raw`` or as
external image URLs.

.. index:: PHP-API, Frontend

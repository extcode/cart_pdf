.. include:: ../../Includes.rst.txt

===============================================
Breaking: #84 - Switch from tcpdf to tc-lib-pdf
===============================================

See `Issue #84 <https://github.com/extcode/cart_pdf/issues/84>`__

Description
===========

tecnickcom/tcpdf 6 gets no security fixes anymore, see
`GHSA-w76r-cf73-c2vx
<https://github.com/tecnickcom/TCPDF/security/advisories/GHSA-w76r-cf73-c2vx>`__.
cart_pdf renders the documents with its maintained successor
``tecnickcom/tc-lib-pdf`` now.

*  ``\Extcode\CartPdf\Service\TcpdfWrapper`` is removed. The documents are
   written with the new class ``\Extcode\CartPdf\Service\PdfDocument``, which
   uses tc-lib-pdf and does not extend a class of the PDF library.
*  The Fluid views are created and rendered by
   ``\Extcode\CartPdf\Service\PdfService``. ``TcpdfWrapper::createView()``
   and ``TcpdfWrapper::renderView()`` are removed with the class. Templates
   are resolved via the TypoScript setting ``view.templateRootPaths`` as
   before.
*  Header and footer are written with the configured ``font``, as the rest
   of the document. TCPDF used its default font Helvetica for them.
*  The fonts are no longer part of the PDF library. The project generates
   the fonts of ``tecnickcom/tc-lib-pdf-font`` or provides its own fonts, see
   :ref:`fonts`.
*  tc-lib-pdf reads local files only from allowed directories and no remote
   files at all. cart_pdf allows the project directory, the public
   directory, the ``fontPath`` and the directories of the files configured in
   the settings, e.g. the logo.
*  tc-lib-pdf converts ``px`` with 96 dpi like CSS, tcpdf 6 used 72 dpi. The
   templates of cart_pdf use ``pt`` for the width of the logo now, which keeps
   its size.
*  The header and footer are written after the content, when the number of
   pages is known. The template ``page`` of header and footer is rendered for
   each page and gets the number of the page in ``{numPage}`` and the number
   of pages in ``{numPages}`` instead of placeholders.
*  The columns of the outer table in the footer templates have a width of
   ``33%`` each. tc-lib-pdf distributes columns without width by their
   content.
*  The headings of tables (``th``) are bold, as tc-lib-pdf renders them by
   default. The stylesheet of cart_pdf aligns them left. TCPDF 6 rendered
   them like the other cells.
*  The setting ``fontStyle`` is removed. It wrote all text of a document in
   one style, e.g. bold. Parts of a text are written bold or italic with
   HTML or CSS, see :ref:`fonts-bold-and-italic`.

The documents look like before, small differences in the spacing are
possible. The configuration moves to site settings, see
:doc:`Breaking-SwitchFromTypoScriptToSiteSettings`.

Affected Installations
======================

All installations. Installations with own templates, own code using
``TcpdfWrapper`` or own fonts are affected in particular.

Migration
=========

*  Generate the fonts, see :ref:`fonts`. Convert own fonts with the tools of
   tc-lib-pdf-font and configure their directory with ``fontPath``.
*  Remove ``fontStyle``. To write all text of a document in a style, add
   e.g. ``div { font-weight: bold; }`` to an own stylesheet.
*  Create a ``PdfDocument`` with ``PageMargins``,
   ``\Extcode\CartPdf\Domain\Model\Dto\PdfLayout`` and
   ``\Extcode\CartPdf\Domain\Model\Dto\PdfFont``, both can be created from
   the settings of a document type with ``createFromSettings()``.
*  Replace the usage of ``TcpdfWrapper`` with ``PdfDocument``: e.g.
   ``writeHtmlCellWithConfig()`` with ``writeHtml()``,
   ``writeHtmlCellWithConfigOnOnePage()`` with ``writeHtmlOnOnePage()``,
   ``measureHtmlCellWithConfig()`` with ``measureHtml()`` and
   ``Output('', 'S')`` with ``output()``.
*  Render own views with ``\TYPO3\CMS\Core\View\ViewFactoryInterface``
   instead of ``TcpdfWrapper::renderView()`` and write the content with
   ``PdfDocument::writeHtml()``.
*  Check own templates: replace ``px`` by ``pt`` to keep sizes, give the
   columns of layout tables a width and move images into one of the allowed
   directories.

.. index:: PHP-API, Frontend

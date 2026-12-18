.. include:: ../../../Includes.rst.txt

==================
Main Configuration
==================

Preparation: Include TypoScript
-------------------------------

The extension comes with several TypoScript configuration files. One for general configuration an one for each type of PDF.
They can be included via site sets or as static TypoScript, see :ref:`installation`.

Preparation: Folder for PDF files
---------------------------------

Furthermore, the folders must be created in which the PDF files are to be stored. The standard
TypoScript configuration sees folder *tx_cart/order_pdf*, *tx_cart/invoice_pdf*, *tx_cart/delivery_pdf* and *tx_cart/credit_note_pdf*
in the fileadmin directory. If another folder should be used, the values are available for each PDF data type
storageRepository and storageFolder ready.

.. WARNING::
   These folders should be protected by appropriate measures against direct access from the Internet.

.. NOTE::
   Please note that the configuration has to be done for both plugin.tx_cart and module.tx_cart,
   because the backend module uses the backend module configurations instead of the frontend at this point
   Plugin configurations.
   The change of the constants adapts to both configurations.

.. _layout-and-stylesheets:

Layout and stylesheets
----------------------

Each document type is configured in ``plugin.tx_cartpdf.<type>Pdf``, e.g.
``plugin.tx_cartpdf.invoicePdf``. Besides the parts and their positions, the
following settings change the layout of all HTML parts:

``lineHeight``
   Line height as a factor of the font size, default ``1.25``.

``lineWidth``
   Width of lines without an own ``style.width``, e.g. of the lines in header
   and footer, in mm, default ``0.2``.

``cellPadding``
   Left and right padding of the HTML parts, in mm, default ``1``. Header and
   footer are written without padding.

``stylesheets``
   Stylesheets for all HTML parts, in the order of their keys. cart_pdf adds
   :file:`EXT:cart_pdf/Resources/Private/Css/Document.css` with the key
   ``10``. Add an own stylesheet with a higher key to override its rules:

   .. code-block:: typoscript

      plugin.tx_cartpdf.invoicePdf.stylesheets.20 = EXT:site_package/Resources/Private/Css/Pdf.css

   tc-lib-pdf supports a subset of CSS, e.g. element and class selectors,
   fonts, colors, borders and text alignment.

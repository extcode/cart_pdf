.. include:: ../../Includes.rst.txt

==================================================
Feature: #84 - Configurable layout and stylesheets
==================================================

See `Issue #84 <https://github.com/extcode/cart_pdf/issues/84>`__

Description
===========

The layout of the HTML parts of a document type is configured with
TypoScript, see :ref:`layout-and-stylesheets`:

.. code-block:: typoscript

   plugin.tx_cartpdf.invoicePdf {
       lineHeight = 1.25
       lineWidth = 0.2
       cellPadding = 1
       stylesheets {
           10 = EXT:cart_pdf/Resources/Private/Css/Document.css
           20 = EXT:site_package/Resources/Private/Css/Pdf.css
       }
   }

The stylesheets apply to all HTML parts of the document, an own stylesheet
with a higher key overrides the rules of cart_pdf.

.. index:: TypoScript

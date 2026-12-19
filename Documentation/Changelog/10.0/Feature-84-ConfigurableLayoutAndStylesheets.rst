.. include:: ../../Includes.rst.txt

==================================================
Feature: #84 - Configurable layout and stylesheets
==================================================

See `Issue #84 <https://github.com/extcode/cart_pdf/issues/84>`__

Description
===========

The layout of the HTML parts of a document type is configured with site
settings, see :ref:`layout-and-stylesheets`:

.. code-block:: yaml
   :caption: config/sites/<site>/settings.yaml

   extcode:
     cartPdf:
       invoice:
         lineHeight: 1.25
         lineWidth: 0.2
         cellPadding: 1
         stylesheets:
           20: 'EXT:site_package/Resources/Private/Css/Pdf.css'

The stylesheets apply to all HTML parts of the document, an own stylesheet
with a higher key overrides the rules of cart_pdf.

.. index:: YAML

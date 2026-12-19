.. include:: ../../Includes.rst.txt

=====================================
Feature: #84 - Configurable font path
=====================================

See `Issue #84 <https://github.com/extcode/cart_pdf/issues/84>`__

Description
===========

The new setting ``fontPath`` of a document type configures a directory with
own fonts in the format of tc-lib-pdf:

.. code-block:: yaml
   :caption: config/sites/<site>/settings.yaml

   extcode:
     cartPdf:
       invoice:
         font: myfont
         fontPath: 'EXT:site_package/Resources/Private/Fonts/'

cart_pdf loads the font from this directory first and falls back to the
fonts of ``tecnickcom/tc-lib-pdf-font``, see :ref:`fonts`.

.. index:: YAML

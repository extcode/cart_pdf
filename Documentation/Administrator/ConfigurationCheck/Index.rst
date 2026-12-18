.. include:: ../../Includes.rst.txt

.. _configuration-check:

===================
Configuration check
===================

cart_pdf checks the configuration of the documents of all sites the way they
are rendered:

*  whether the fonts of ``tecnickcom/tc-lib-pdf-font`` are generated, see
   :ref:`fonts`,
*  whether the configured ``font`` and ``fontStyle`` can be loaded and the
   ``fontPath`` exists,
*  whether the stylesheets and the files configured in TypoScript, e.g. the
   logo, exist,
*  whether the storage folder of the documents exists and the storage is
   writable.

The TypoScript configuration of the backend module of the root page of each
site is checked, as the documents are rendered in the backend with it.
Document types without configuration are left out.

Status report
=============

With ``typo3/cms-reports`` installed, the result is shown in the module
:guilabel:`System > Reports > Status Report` in the section "Cart PDF".

Command
=======

.. code-block:: bash

   vendor/bin/typo3 cart_pdf:check

The command fails with a problem in the configuration, e.g. to check the fonts
after a deployment. Missing generated fonts are only a warning, as they are
not needed if all document types use fonts of their ``fontPath``.

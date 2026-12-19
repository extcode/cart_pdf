.. include:: ../../Includes.rst.txt

=================================================
Breaking: Switch from TypoScript to site settings
=================================================

Description
===========

The documents are configured with site settings instead of TypoScript. The
site sets of cart_pdf define all settings with their type and default, see
:ref:`site-settings`.

*  The TypoScript ``plugin.tx_cartpdf`` and ``module.tx_cartpdf`` is removed,
   including the static TypoScript templates. The site sets have to be added
   to the site.
*  A document is rendered with the settings of the site which contains the
   storage page of the order. The configuration no longer depends on the page
   which is selected in the backend.
*  The settings of a document type move from ``plugin.tx_cartpdf.<type>Pdf``
   to ``extcode.cartPdf.<type>``, e.g. ``extcode.cartPdf.invoice`` and
   ``extcode.cartPdf.creditNote``. The template paths move from
   ``plugin.tx_cartpdf.view`` to ``extcode.cartPdf.view``.
*  Numbers are configured without unit, e.g. ``margin: 30`` instead of
   ``margin = 30mm``. A value of the wrong type is ignored and the default is
   used.
*  The lines of the summary are configured in
   ``extcode.cartPdf.<type>.body.order.summary.fields`` instead of being
   copied from ``plugin.tx_cart.settings.showCartAction.summary``.
*  The unused setting ``debug`` is removed.
*  ``\Extcode\CartPdf\Configuration\DocumentTypeConfigurations`` reads the
   settings of a document type. ``PdfService``, ``FileWriterService`` and
   ``DocumentSubjectFileWriterService`` get it injected instead of the
   ``ConfigurationManager``.

Affected Installations
======================

All installations.

Migration
=========

*  Add the site sets of the required document types to the site, see
   :ref:`installation`, and remove the static TypoScript templates of
   cart_pdf.
*  Move the own TypoScript of cart_pdf to the :file:`settings.yaml` of the
   site or of the site set of a site package, e.g.:

   .. code-block:: typoscript
      :caption: Before

      plugin.tx_cartpdf.invoicePdf {
          storageRepository = 2
          header.margin = 35mm
          stylesheets.20 = EXT:site_package/Resources/Private/Css/Pdf.css
      }

   .. code-block:: yaml
      :caption: After, config/sites/<site>/settings.yaml

      extcode:
        cartPdf:
          invoice:
            storageRepository: 2
            header:
              margin: 35
            stylesheets:
              20: 'EXT:site_package/Resources/Private/Css/Pdf.css'

*  Remove parts by overriding their template with an empty one, settings can
   not be removed like with ``>`` in TypoScript.
*  Configure the lines of the summary in ``body.order.summary.fields`` if
   ``plugin.tx_cart.settings.showCartAction.summary`` was changed.

.. index:: TypoScript, YAML

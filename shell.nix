{
  pkgs ? import <nixpkgs> { }
  ,phps ? import (builtins.fetchTarball "https://github.com/fossar/nix-phps/archive/master.tar.gz")
  ,phpVersion ? "php82"
}:

let
  # nixpkgs replaces PHP versions at end of life by an alias which throws,
  # nix-phps still provides them
  phpFromNixpkgs = builtins.tryEval (pkgs.${phpVersion} or null);
  phpsPackages = phps.packages.${builtins.currentSystem};
  phpVersionPkgs =
    if (phpFromNixpkgs.success && phpFromNixpkgs.value != null) then phpFromNixpkgs.value
    else if (phpsPackages ? ${phpVersion}) then phpsPackages.${phpVersion}
    else throw "PHP version ${phpVersion} is provided neither by nixpkgs nor by nix-phps";
  php = phpVersionPkgs.buildEnv {
    extensions = { enabled, all }: enabled ++ (with all; [
      xdebug
    ]);

    extraConfig = ''
      xdebug.mode = debug
      memory_limit = 4G
    '';
  };
  inherit(phpVersionPkgs.packages) composer;

  projectInstall = pkgs.writeShellApplication {
    name = "project-install";
    runtimeInputs = [
      php
      composer
    ];
    text = ''
      composer update --prefer-dist --no-progress
    '';
  };

  projectCgl = pkgs.writeShellApplication {
    name = "project-cgl";

    runtimeInputs = [
      php
    ];

    text = ''
      "$PROJECT_ROOT/Build/Scripts/cgl.sh"
    '';
  };

  projectCglFix = pkgs.writeShellApplication {
    name = "project-cgl-fix";

    runtimeInputs = [
      php
    ];

    text = ''
      "$PROJECT_ROOT/Build/Scripts/cgl.sh" --fix
    '';
  };

  projectLintPhp = pkgs.writeShellApplication {
    name = "project-lint-php";

    runtimeInputs = [
      php
    ];

    text = ''
      "$PROJECT_ROOT/Build/Scripts/lint-php.sh"
    '';
  };

  projectLintTypos = pkgs.writeShellApplication {
    name = "project-lint-typos";

    runtimeInputs = [
      pkgs.typos
    ];

    text = ''
      "$PROJECT_ROOT/Build/Scripts/lint-typos.sh"
    '';
  };

  projectLintTyposFix = pkgs.writeShellApplication {
    name = "project-lint-typos-fix";

    runtimeInputs = [
      pkgs.typos
    ];

    text = ''
      "$PROJECT_ROOT/Build/Scripts/lint-typos.sh" --fix
    '';
  };

  projectLintTypoScript = pkgs.writeShellApplication {
    name = "project-lint-typoscript";

    runtimeInputs = [
      php
    ];

    text = ''
      "$PROJECT_ROOT/Build/Scripts/lint-typoscript.sh"
    '';
  };

  projectLintXml = pkgs.writeShellApplication {
    name = "project-lint-xml";

    runtimeInputs = [
      pkgs.libxml2
    ];

    text = ''
      "$PROJECT_ROOT/Build/Scripts/lint-xml.sh"
    '';
  };

  projectLintYaml = pkgs.writeShellApplication {
    name = "project-lint-yaml";

    runtimeInputs = [
      pkgs.yamllint
    ];

    text = ''
      "$PROJECT_ROOT/Build/Scripts/lint-yaml.sh"
    '';
  };

  projectLint = pkgs.writeShellApplication {
    name = "project-lint";

    runtimeInputs = [
      projectLintPhp
      projectLintTypos
      projectLintTypoScript
      projectLintXml
      projectLintYaml
    ];

    text = ''
      project-lint-php
      project-lint-typos
      project-lint-typoscript
      project-lint-xml
      project-lint-yaml
    '';
  };

  projectPhpstan = pkgs.writeShellApplication {
    name = "project-phpstan";

    runtimeInputs = [
      php
    ];

    text = ''
      "$PROJECT_ROOT/Build/Scripts/phpstan.sh"
    '';
  };

  projectTestUnit = pkgs.writeShellApplication {
    name = "project-test-unit";
    runtimeInputs = [
      php
    ];
    text = ''
      "$PROJECT_ROOT/Build/Scripts/phpunit.sh" unit
    '';
  };

  projectTestFunctional = pkgs.writeShellApplication {
    name = "project-test-functional";
    runtimeInputs = [
      php
    ];
    text = ''
      "$PROJECT_ROOT/Build/Scripts/phpunit.sh" functional
    '';
  };

  projectTestDocuments = pkgs.writeShellApplication {
    name = "project-test-documents";
    runtimeInputs = [
      pkgs.imagemagick
      pkgs.poppler-utils
    ];
    text = ''
      export SUBSTITUTE_FONTS_PATH="${pkgs.gyre-fonts}/share/fonts/opentype"
      "$PROJECT_ROOT/Build/Scripts/compare-documents.sh"
    '';
  };

  projectTestDocumentsUpdate = pkgs.writeShellApplication {
    name = "project-test-documents-update";
    runtimeInputs = [
      pkgs.imagemagick
      pkgs.poppler-utils
    ];
    text = ''
      export SUBSTITUTE_FONTS_PATH="${pkgs.gyre-fonts}/share/fonts/opentype"
      "$PROJECT_ROOT/Build/Scripts/compare-documents.sh" --update
    '';
  };

in pkgs.mkShell {
  name = "TYPO3 Extension cart";
  buildInputs = [
    pkgs.imagemagick
    pkgs.libxml2
    pkgs.poppler-utils
    pkgs.typos
    pkgs.yamllint
    php
    composer
    projectInstall
    projectCgl
    projectCglFix
    projectLint
    projectLintPhp
    projectLintTypos
    projectLintTyposFix
    projectLintTypoScript
    projectLintXml
    projectLintYaml
    projectPhpstan
    projectTestUnit
    projectTestFunctional
    projectTestDocuments
    projectTestDocumentsUpdate
  ];

  shellHook = ''
    export PROJECT_ROOT="$(pwd)"
    export SUBSTITUTE_FONTS_PATH="${pkgs.gyre-fonts}/share/fonts/opentype"

    export typo3DatabaseDriver=pdo_sqlite
  '';
}

curl -f -o src/DependencyInjection/CompilerPass/ExponentialMediaInstallerArgumentsPass.php \
  https://raw.githubusercontent.com/se7enxweb/exponential-platform-nexus/v1.2.0.9/src/DependencyInjection/CompilerPass/ExponentialMediaInstallerArgumentsPass.php
sed -i 's/^\( *\)"devDependencies": {$/&\n\1\1"webpack-sources": "^3.6.0",/' package.json

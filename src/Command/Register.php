<?php

namespace VLight\Command;

use VLight\Application\Command;

/**
 * Registers core commands to the CLI application.
 */
class Register
{
    public function core(Command $cli): void
    {
        $cli->register('help', fn($argv) => Core::help()($argv))->info('Show help information');
        $cli->register('help:add', Core::helpAdd())->info('Show detailed help for add / add:<type>');
        $cli->registerAlias('-h', 'help')->infoAlias('help');
        $cli->register('version', Core::version())->info('Show application version');
        $cli->registerAlias('-v', 'version')->infoAlias('version');
        $cli->register('server', Server::server())->info('Start the development server');
        $cli->registerAlias('-s', 'server')->infoAlias('server');
        $cli->register('list', Core::list($cli))->info('List all available commands');
        $cli->register('add', Add::handle())->info('Add a new component');
        $cli->registerAlias('make', 'add')->infoAlias('add');
        $cli->register('add:controller', Add::controller())->info('Create a new controller');
        $cli->register('add:model', Add::model())->info('Create a new model');
        $cli->register('add:view', Add::view())->info('Create a new view');
        $cli->register('add:command', Add::command())->info('Create a new command');
        $cli->register('add:middleware', Add::middleware())->info('Create a new middleware');
        $cli->register('add:mail', Add::mail())->info('Create a new mail class');
        $cli->register('test', Test::handle())->info('Run test suite (phpunit)');
        $cli->register('report:ai', ReportAI::handle())->info('Ask the AI how to fix an error from the logs');
        $cli->register('phar', PharTool::handle())->info('PHAR tools: build, view, extract (php vli phar for help)');
        $cli->register('phar:build', PharTool::buildCommand(), true)->info('Build a PHAR (config-build.json or options)');
        $cli->register('phar:view', PharTool::viewCommand())->info('Show info, files, stub or one file of a PHAR');
        $cli->register('phar:extract', PharTool::extractCommand())->info('Extract a PHAR');
        $cli->register('doc', Doc::handle(), true)->info('Documentation: doc:run, doc:build');
        $cli->register('doc:run', Doc::run(), true)->info('Serve the docs locally with live reload (MkDocs)');
        $cli->register('doc:build', Doc::build(), true)->info('Build the docs as static HTML into site/');
    }
}

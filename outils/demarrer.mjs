import { spawn, spawnSync } from 'node:child_process'
import { existsSync, mkdirSync } from 'node:fs'
import net from 'node:net'
import path from 'node:path'
import { fileURLToPath } from 'node:url'

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..')
const windows = process.platform === 'win32'
const windowsPhp = 'C:\\php83\\php.exe'
const php = process.env.PHP_BINARY || (windows && existsSync(windowsPhp) ? windowsPhp : 'php')
const phpConfig = path.join(root, '.local/php')
const phpEnv = windows && existsSync(path.join(phpConfig, 'php.ini'))
    ? {
        ...process.env,
        PHPRC: phpConfig,
        PHP_INI_SCAN_DIR: path.join(phpConfig, 'conf.d'),
    }
    : process.env
const vite = path.join(root, 'frontend/node_modules/vite/bin/vite.js')
const router = path.join(
    root,
    'backend/catalogue/vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php',
)
const children = []
let closing = false

function listening(port) {
    return new Promise((resolve) => {
        const socket = net.createConnection({ host: '127.0.0.1', port })
        socket.setTimeout(700)
        socket.once('connect', () => {
            socket.destroy()
            resolve(true)
        })
        socket.once('error', () => {
            socket.destroy()
            resolve(false)
        })
        socket.once('timeout', () => {
            socket.destroy()
            resolve(false)
        })
    })
}

function stop(code = 0) {
    if (closing) return
    closing = true
    for (const child of children) child.kill()
    process.exitCode = code
}

function start(command, args, cwd, env = process.env) {
    const child = spawn(command, args, {
        cwd,
        env,
        stdio: 'inherit',
        windowsHide: true,
    })
    children.push(child)
    child.on('error', (error) => {
        console.error(error.message)
        stop(1)
    })
    child.on('exit', (code) => {
        if (!closing) {
            console.error(
                'Un serveur s’est arrêté. Relance cette commande après correction.',
            )
            stop(code || 1)
        }
    })
}

process.on('SIGINT', () => stop())
process.on('SIGTERM', () => stop())

if (spawnSync(php, ['-v'], { env: phpEnv, stdio: 'ignore', windowsHide: true }).status !== 0) {
    console.error('PHP est introuvable ou ne démarre pas. Vérifie php -v ou PHP_BINARY.')
    process.exitCode = 1
} else if (!existsSync(vite) || !existsSync(router)) {
    console.error('Installe les dépendances avec npm ci dans frontend et composer install dans backend/catalogue.')
    process.exitCode = 1
} else if (!(await listening(3306))) {
    console.error(windows
        ? 'Démarre MySQL dans WampServer, puis relance cette commande.'
        : 'Démarre MySQL sur le port 3306, puis relance cette commande.')
    process.exitCode = 1
} else {
    if (!(await listening(8000))) {
        const uploadTemp = path.join(root, 'backend/catalogue/storage/app/private/uploads-tmp')
        mkdirSync(uploadTemp, { recursive: true })
        console.log('Démarrage de Catalogue sur le port 8000…')
        start(
            php,
            [
                '-d',
                `upload_tmp_dir=${uploadTemp}`,
                '-d',
                'display_errors=Off',
                '-S',
                '127.0.0.1:8000',
                '-t',
                path.join(root, 'backend/catalogue/public'),
                router,
            ],
            path.join(root, 'backend/catalogue/public'),
            phpEnv,
        )
    } else
        console.log(
            'Le port Catalogue 8000 est déjà utilisé ; son serveur est conservé.',
        )

    const commandesPublic = path.join(root, 'backend/commandes/public')
    const commandesRouter = path.join(
        root,
        'backend/commandes/vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php',
    )
    if (existsSync(commandesRouter) && !(await listening(8001))) {
        console.log('Démarrage de Commandes sur le port 8001…')
        start(
            php,
            ['-d', 'display_errors=Off', '-S', '127.0.0.1:8001', '-t', commandesPublic, commandesRouter],
            commandesPublic,
            phpEnv,
        )
    }

    if (!(await listening(5173))) {
        console.log('Démarrage de React sur le port 5173…')
        start(process.execPath, [vite], path.join(root, 'frontend'))
    } else
        console.log(
            'Le port React 5173 est déjà utilisé ; son serveur est conservé.',
        )

    console.log('\nHome Made : http://127.0.0.1:5173/')
    if (children.length > 0) {
        console.log(
            'Garde ce terminal ouvert. Ctrl+C arrête les serveurs lancés par cette commande.\n',
        )
    } else {
        console.log(
            'Les deux serveurs tournent déjà. Pour les arrêter, utilise leurs terminaux d’origine.\n',
        )
    }
}

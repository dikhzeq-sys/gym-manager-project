const net = require('node:net');
const readline = require('node:readline');

const port = Number(process.argv[2]);
if (!Number.isInteger(port) || port < 1024 || port > 65535) {
    throw new Error('A local test port is required');
}

net.createServer((socket) => {
    let receiving = false;
    let size = 0;
    socket.on('error', () => socket.destroy());
    socket.setTimeout(5000, () => socket.destroy());
    socket.write('220 localhost Gym Manager test SMTP\r\n');

    readline.createInterface({ input: socket, crlfDelay: Infinity }).on('line', (line) => {
        if (receiving) {
            if (line === '.') {
                receiving = false;
                socket.write('250 Message accepted\r\n');
                process.stdout.write('Accepted test message (' + size + ' bytes)\n');
            } else {
                size += Buffer.byteLength(line) + 2;
            }
        } else if (/^(EHLO|HELO|RSET|NOOP)( |$)|^(MAIL FROM:|RCPT TO:)/i.test(line)) {
            socket.write('250 localhost\r\n');
        } else if (line === 'DATA') {
            size = 0;
            receiving = true;
            socket.write('354 Continue with message\r\n');
        } else if (line === 'QUIT') {
            socket.end('221 Closing connection\r\n');
        } else {
            socket.write('502 Command not implemented\r\n');
        }
    });
}).listen(port, '127.0.0.1', () => process.stdout.write('SMTP fixture ready\n'));

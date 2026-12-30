/* What the pieces of the connectivity center say in one language. A piece adds two files beside this one and changes nothing here. */
import { piecesOnDisk } from '../../lib/piecesOnDisk.js';
import { byPiece } from './words.js';

export default byPiece(import.meta.env ? import.meta.glob('./*.ar.js', { eager: true, import: 'default' }) : piecesOnDisk(import.meta.url, /\.ar\.js$/));

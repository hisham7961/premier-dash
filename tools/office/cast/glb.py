"""Writes glTF (binary) with quantised numbers. Small on purpose: only what the people of the office need."""
import json
import struct

import numpy as np

KIND = {'int8': 5120, 'uint8': 5121, 'int16': 5122, 'uint16': 5123, 'uint32': 5125, 'float32': 5126}
SHAPE = {1: 'SCALAR', 2: 'VEC2', 3: 'VEC3', 4: 'VEC4', 16: 'MAT4'}


class Glb:
    def __init__(self, extras=None):
        self.parts, self.size = [], 0
        self.json = {'asset': {'version': '2.0', 'generator': 'tools/office/cast', **({'extras': extras} if extras else {})},
                     'extensionsUsed': ['KHR_mesh_quantization'], 'extensionsRequired': ['KHR_mesh_quantization'],
                     'accessors': [], 'bufferViews': [], 'nodes': [], 'scenes': [{'nodes': []}], 'scene': 0}

    def accessor(self, a, normalized=False, target=None, bounds=False):
        """Rows of numbers; a row is padded to four bytes as the format asks."""
        a = np.ascontiguousarray(a)
        rows, wide = a.shape[0], (a.shape[1] if a.ndim > 1 else 1)
        raw = a.reshape(rows, wide)
        step = raw.itemsize * wide
        stride = None
        if target == 34962 and step % 4:
            stride = step + 4 - step % 4
            padded = np.zeros((rows, stride), 'u1')
            padded[:, :step] = raw.view('u1').reshape(rows, step)
            raw = padded
        data = raw.tobytes()
        view = {'buffer': 0, 'byteOffset': self.size, 'byteLength': len(data)}
        if stride:
            view['byteStride'] = stride
        if target:
            view['target'] = target
        data += b'\0' * (-len(data) % 4)
        self.parts.append(data)
        self.size += len(data)
        self.json['bufferViews'].append(view)
        it = {'bufferView': len(self.json['bufferViews']) - 1, 'componentType': KIND[a.dtype.name], 'count': rows, 'type': SHAPE[wide]}
        if normalized:
            it['normalized'] = True
        if bounds:
            flat = a.reshape(rows, wide)
            it['min'], it['max'] = [x.item() for x in flat.min(0)], [x.item() for x in flat.max(0)]
        self.json['accessors'].append(it)
        return len(self.json['accessors']) - 1

    def node(self, root=True, **what):
        self.json['nodes'].append(what)
        if root:
            self.json['scenes'][0]['nodes'].append(len(self.json['nodes']) - 1)
        return len(self.json['nodes']) - 1

    def put(self, key, what):
        self.json.setdefault(key, []).append(what)
        return len(self.json[key]) - 1

    def save(self, path):
        self.json['buffers'] = [{'byteLength': self.size}]
        head = json.dumps(self.json, separators=(',', ':')).encode()
        head += b' ' * (-len(head) % 4)
        body = b''.join(self.parts)
        with open(path, 'wb') as f:
            f.write(struct.pack('<III', 0x46546C67, 2, 12 + 8 + len(head) + 8 + len(body)))
            f.write(struct.pack('<II', len(head), 0x4E4F534A) + head + struct.pack('<II', len(body), 0x004E4942) + body)

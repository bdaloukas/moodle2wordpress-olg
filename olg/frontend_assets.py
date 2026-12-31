"""Move generated JS/CSS and update the path-hashed WordPress catalogs."""
import hashlib
import json
from pathlib import PurePosixPath
import re


def path_hash(path):
    return hashlib.md5(path.encode('utf-8'), usedforsecurity=False).hexdigest()


def rewrite_entrypoint(data, moves):
    """Change exact PHP string literals, leaving handles/dependencies intact."""
    for old,new in sorted(moves.items()):
        for quote in (b"'",b'"'):
            data=data.replace(quote+old.encode()+quote,quote+new.encode()+quote)
    return data


def rewrite_references(data,moves):
    """Only change gettext reference comments, never message IDs/values."""
    def line(match):
        text=match[0]
        for old,new in sorted(moves.items()):
            text=re.sub(rb'(?<!\S)'+re.escape(old.encode())+rb'(?=:\d+|\s|$)',new.encode(),text)
        return text
    return re.sub(rb'^#:[^\r\n]*',line,data,flags=re.MULTILINE)


def relocate(result, paths, relocated):
    frontend = {p: "generated/" + p for p in paths}
    for old,new in sorted(frontend.items()):
        if new in result: raise ValueError(f'Generated frontend destination collision: {new}')
        result[new] = result.pop(old)
        relocated[old] = new
    if 'octopus-learning-games.php' in result:
        result['octopus-learning-games.php']=rewrite_entrypoint(result['octopus-learning-games.php'],frontend)
    for old in list(result):
        if not old.startswith('languages/'): continue
        suffix=PurePosixPath(old).suffix
        if suffix in {'.po','.pot'}:
            result[old]=rewrite_references(result[old],frontend)
        elif suffix=='.json':
            data=json.loads(result[old]);source=data.get('source')
            if not isinstance(source,str) or source not in frontend:continue
            old_hash=path_hash(source)
            if not old.endswith('-'+old_hash+'.json'):raise ValueError(f'Unexpected path-hashed catalog name: {old}')
            data['source']=frontend[source];new=old.removesuffix(old_hash+'.json')+path_hash(data['source'])+'.json'
            if new in result:raise ValueError(f'Language catalog relocation collision: {new}')
            result[new]=(json.dumps(data,ensure_ascii=False,indent=2)+'\n').encode();result.pop(old)
            relocated[old] = new
    return frontend


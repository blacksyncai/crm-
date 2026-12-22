import{r as h,j as t,c as Ot}from"./index-Bk8vT4bD.js";import{u as Dt,A as Ut,m as rt,a as It,b as Je}from"./arrow-up-CPkB0FwZ.js";import{S as Bt}from"./sparkles-CvoYp9px.js";import{c as fe,X as St,C as Qe,M as qt}from"./x-iMidCKxc.js";import"./_commonjsHelpers-CqkleIqs.js";const kt={name:"copy",size:24,node:[["rect",{width:"14",height:"14",x:"8",y:"8",rx:"2",ry:"2",key:"17jyea"}],["path",{d:"M4 16c-1.1 0-2-.9-2-2V4c0-1.1.9-2 2-2h10c1.1 0 2 .9 2 2",key:"zix9uf"}]]};kt.node;const Wt=fe(kt),jt={name:"mic-off",size:24,node:[["path",{d:"M12 19v3",key:"npa21l"}],["path",{d:"M15 9.34V5a3 3 0 0 0-5.68-1.33",key:"1gzdoj"}],["path",{d:"M16.95 16.95A7 7 0 0 1 5 12v-2",key:"cqa7eg"}],["path",{d:"M18.89 13.23A7 7 0 0 0 19 12v-2",key:"16hl24"}],["path",{d:"m2 2 20 20",key:"1ooewy"}],["path",{d:"M9 9v3a3 3 0 0 0 5.12 2.12",key:"r2i35w"}]]};jt.node;const Yt=fe(jt),At={name:"mic",size:24,node:[["path",{d:"M12 19v3",key:"npa21l"}],["path",{d:"M19 10v2a7 7 0 0 1-14 0v-2",key:"1vc78b"}],["rect",{x:"9",y:"2",width:"6",height:"13",rx:"3",key:"s6n7sd"}]]};At.node;const Gt=fe(At),Tt={name:"square-check-big",size:24,node:[["path",{d:"M21 10.656V19a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h12.344",key:"2acyp4"}],["path",{d:"m9 11 3 3L22 4",key:"1pflzl"}]],aliases:["check-square"]};Tt.node;const Kt=fe(Tt),Et={name:"square",size:24,node:[["rect",{width:"18",height:"18",x:"3",y:"3",rx:"2",key:"afitv7"}]]};Et.node;const Xt=fe(Et),Rt={name:"volume-2",size:24,node:[["path",{d:"M11 4.702a.705.705 0 0 0-1.203-.498L6.413 7.587A1.4 1.4 0 0 1 5.416 8H3a1 1 0 0 0-1 1v6a1 1 0 0 0 1 1h2.416a1.4 1.4 0 0 1 .997.413l3.383 3.384A.705.705 0 0 0 11 19.298z",key:"uqj9uw"}],["path",{d:"M16 9a5 5 0 0 1 0 6",key:"1q6k2b"}],["path",{d:"M19.364 18.364a9 9 0 0 0 0-12.728",key:"ijwkga"}]]};Rt.node;const $t=fe(Rt),Ct={name:"volume-x",size:24,node:[["path",{d:"M11 4.702a.7.7 0 0 0-1.203-.498L6.413 7.587A1.4 1.4 0 0 1 5.416 8H3a1 1 0 0 0-1 1v6a1 1 0 0 0 1 1h2.416a1.4 1.4 0 0 1 .997.413l3.383 3.384A.7.7 0 0 0 11 19.298z",key:"1p7khw"}],["path",{d:"m16.5 14.5 5-5",key:"cul3yw"}],["path",{d:"m16.5 9.5 5 5",key:"1akey5"}]]};Ct.node;const Vt=fe(Ct);function Ht(e){let o=e;return()=>{o=o+1831565813|0;let c=Math.imul(o^o>>>15,1|o);return c=c+Math.imul(c^c>>>7,61|c)^c,((c^c>>>14)>>>0)/4294967296}}const Jt=e=>Math.min(1,Math.max(0,e));function Ze(e,o,c){const f=Jt((c-e)/(o-e));return f*f*(3-2*f)}function Ne(e,o,c){const f=Math.max(c-Math.abs(e-o),0)/c;return Math.max(e,o)+f*f*c*.25}function zt(e){const o=Math.hypot(e[0],e[1],e[2])||1;return[e[0]/o,e[1]/o,e[2]/o]}function Pt(e,o){const c=new Float32Array(e*3),f=new Float32Array(e*3);for(let g=0;g<e;g++){const[R,S]=o(g);c.set(R,g*3),f.set(S,g*3)}return{pos:c,nor:f}}const Fe=1,Qt=-1.1,je=.05,et=.16,be=-.1;function xe(e){const o=(e-.5)/.5;let c=0,f=0;if(Math.abs(o)<1){const S=Math.sqrt(1-o*o);c=.37*S*(1+.3*o),f=.42*S*(1+.2*o)}let g=0,R=0;if(e<.3){const S=et+(be-e)*1.9;g=-Ne(-Ne(et,S,.16),-1,.3),R=et+.14*Ze(be,be-.5,e)}return{rx:Ne(c,g,.03),rz:Ne(f,R,.03),cz:-.03+.07*Ze(-.1,.25,e),n:2+.6*Ze(be-.05,be-.55,e)}}function Se(e,o){const{rx:c,rz:f,cz:g,n:R}=xe(e),S=Math.cos(o),n=Math.sin(o),k=2/R;return[c*Math.sign(S)*Math.abs(S)**k,e,g+f*Math.sign(n)*Math.abs(n)**k]}function Zt(e){const o=Ht(7),c=600,f=(Fe-Qt)/c,g=new Float32Array(c);let R=0;for(let n=0;n<c;n++){const k=xe(Fe-n*f),C=xe(Fe-(n+1)*f),u=k.rx+k.rz+C.rx+C.rz,w=Math.hypot(f,(C.rx+C.rz-k.rx-k.rz)/2);R+=u*w,g[n]=R}const S=.004;return Pt(e,()=>{const n=o()*R;let k=0,C=c-1;for(;k<C;){const P=k+C>>1;g[P]<n?k=P+1:C=P}const u=Fe-(k+o())*f,{rx:w,rz:m}=xe(u),U=Math.max(w,m)||1;let T=0;for(let P=0;P<12;P++){T=o()*Math.PI*2;const J=Math.hypot(w*Math.sin(T),m*Math.cos(T));if(o()*U<=J)break}const I=Se(u,T),_=Se(u,T+S),p=Se(u,T-S),O=Se(u+S,T),B=Se(u-S,T),K=[_[0]-p[0],_[1]-p[1],_[2]-p[2]],y=[O[0]-B[0],O[1]-B[1],O[2]-B[2]];let v=zt([K[1]*y[2]-K[2]*y[1],K[2]*y[0]-K[0]*y[2],K[0]*y[1]-K[1]*y[0]]);return I[0]*v[0]+(Math.max(0,u-.5)+.05)*v[1]+(I[2]-xe(u).cz)*v[2]<0&&(v=[-v[0],-v[1],-v[2]]),I[1]+=je,[I,v]})}const le={x:.15,y:je+.47,halfWidth:.066,halfHeight:.02};function en(e){const o=Ht(83);return Pt(e,c=>{const f=c%2===0?1:-1;let g=0,R=0;do g=o()*2-1,R=o()*2-1;while(Math.abs(R)>(1-g*g)**.7);const S=f*(le.x+g*le.halfWidth),n=le.y+R*le.halfHeight+.012*g,{rx:k,rz:C,cz:u,n:w}=xe(n-je),U=(1-Math.min(.999,Math.abs(S)/k)**w)**(1/w),T=u+C*U+.006;return[[S,n,T],zt([S/(k*k),0,C*U/(C*C)])]})}const tn=-.72,nn=1,an=`
attribute vec3 aPos;
attribute vec3 aNor;
attribute vec3 aSeed;
attribute float aKind;  // 0: the surface. 1: an eye. 2: a halo ring. 3: an arm. 4: a hand.
attribute vec3 aArm;    // limbs only. x: how far along (0 shoulder..1 hand, or along a line/ring), y: around or across, z: which arm (0 right, 1 left)

uniform vec2 uCenter;
uniform vec2 uScale;
uniform float uSize;
uniform float uTime;

uniform vec2 uBody;     // yaw, pitch of the whole figure
uniform vec2 uHead;     // extra yaw, pitch of the head, bending at the neck
uniform float uRoll;    // sideways tilt of the head, bending at the neck
uniform vec3 uPointer;  // xy: where it is, in shape units; z: presence 0..1
uniform vec2 uRipple;   // seconds since it started, strength

uniform float uListen;
uniform float uThink;
uniform float uGrid;
uniform float uRows;
uniform float uBars;
uniform float uVoice;
uniform float uEyes;
uniform float uHalo;
uniform float uHaloStyle;   // which ring: see the HALO block
uniform float uSpeak;
uniform float uGlitch;
uniform float uSleep;
uniform float uShed;
uniform float uLevel;   // how loud the microphone is right now, 0..1
uniform vec2 uMouth;    // x: how open, 0..1, or below 0 when nothing drives it; y: width, 1 = neutral

uniform vec4 uArmA0;    // hand x, hand y, reach, bend
uniform vec4 uArmA1;
uniform vec4 uArmB0;    // line end x, line end y, line, ring
uniform vec4 uArmB1;
uniform vec4 uArmC0;    // dust, warm, occlude, -
uniform vec4 uArmC1;
uniform vec4 uRect0;    // the rectangle a ring goes round: left, top, right, bottom (y up)
uniform vec4 uRect1;
uniform vec4 uOcc;      // the rectangle the figure stands behind, same order
uniform vec2 uOccOn;    // x: how hidden the bust is inside it, y: the band limbs show in
uniform vec4 uHug;      // the rectangle the body pours itself round: left, top, right, bottom (y up)
uniform vec3 uHugOn;    // x: how far round the frame has grown, y: the scan line across it, z: the scan line's height
uniform vec3 uHugFlow;  // x: how much the frame is moving, 0 still..1 flowing; y: how far it has flowed; z: its corner radius
uniform float uPx;      // one CSS pixel, in shape units
uniform float uDpr;
uniform float uDensity; // light per grain; less when the figure is drawn small

varying float vAlpha;
varying vec3 vColor;

const float CAMERA = 5.0;
const float CHIN = ${je.toFixed(3)};
const float HUG_CUT = ${tn.toFixed(3)};
const float HUG_SINK = 0.3;
uniform float uHugGain;
const vec2 EYE = vec2(${le.x.toFixed(3)}, ${le.y.toFixed(3)});
const vec2 EYE_HALF = vec2(${le.halfWidth.toFixed(3)}, ${le.halfHeight.toFixed(3)});

float hash(float n) {
  return fract(sin(n * 12.9898) * 43758.5453);
}

vec2 roundRect(float s, vec4 r, float k) {
  vec2 c = vec2(r.x + r.z, r.y + r.w) * 0.5;
  vec2 h = max(vec2(r.z - r.x, r.y - r.w) * 0.5, vec2(0.0001));
  k = min(k, min(h.x, h.y));
  float sx = h.x - k;
  float sy = h.y - k;
  float arc = 1.5708 * k;
  float total = 4.0 * sx + 4.0 * sy + 4.0 * arc;
  float d = fract(s) * total;
  float e1 = sy;
  float e2 = e1 + arc;
  float e3 = e2 + 2.0 * sx;
  float e4 = e3 + arc;
  float e5 = e4 + 2.0 * sy;
  float e6 = e5 + arc;
  float e7 = e6 + 2.0 * sx;
  float e8 = e7 + arc;
  vec2 q = vec2(-h.x, -sy + d - e8);
  if (d < e1) q = vec2(-h.x, d);
  else if (d < e2) q = vec2(-sx, sy) + k * vec2(cos(3.1416 - (d - e1) / k), sin(3.1416 - (d - e1) / k));
  else if (d < e3) q = vec2(-sx + d - e2, h.y);
  else if (d < e4) q = vec2(sx, sy) + k * vec2(cos(1.5708 - (d - e3) / k), sin(1.5708 - (d - e3) / k));
  else if (d < e5) q = vec2(h.x, sy - (d - e4));
  else if (d < e6) q = vec2(sx, -sy) + k * vec2(cos(-(d - e5) / k), sin(-(d - e5) / k));
  else if (d < e7) q = vec2(sx - (d - e6), -h.y);
  else if (d < e8) q = vec2(-sx, -sy) + k * vec2(cos(-1.5708 - (d - e7) / k), sin(-1.5708 - (d - e7) / k));
  return c + q;
}

vec3 turn(vec3 v, vec2 by) {
  float cy = cos(by.x);
  float sy = sin(by.x);
  float cp = cos(by.y);
  float sp = sin(by.y);
  vec3 a = vec3(cy * v.x + sy * v.z, v.y, -sy * v.x + cy * v.z);
  return vec3(a.x, cp * a.y - sp * a.z, sp * a.y + cp * a.z);
}

void main() {
  vec3 n0 = normalize(aNor + 0.0001);

  float surface = 1.0 - step(0.5, aKind);
  float isEye = step(0.5, aKind) * (1.0 - step(1.5, aKind));
  float isRing = step(1.5, aKind) * (1.0 - step(2.5, aKind));
  float isTube = step(2.5, aKind) * (1.0 - step(3.5, aKind));
  float isHand = step(3.5, aKind);
  float isLimb = isTube + isHand;

  float hy = aPos.y - CHIN;                    // height above the chin
  float head = smoothstep(0.08, 0.26, hy);     // 1 on the head, 0 on the body
  float front = smoothstep(0.0, 0.6, n0.z);    // 1 on the side that faces out
  float around = atan(aPos.x, aPos.z);         // angle about the spine

  float glow = 0.0;
  float lift = 0.0;

  glow += uListen * head * front * 0.16;

  float reach = distance(aPos, vec3(0.0, CHIN + 0.5, 0.35));
  float ring = exp(-pow((reach - uRipple.x * 1.7) * 8.0, 2.0)) * exp(-uRipple.x * 2.2) * uRipple.y;
  glow += ring * 0.8;
  lift += ring * 0.05;

  float band = floor(hy * 10.0);
  float speed = (hash(band) - 0.5) * 5.0;
  float streak = pow(0.5 + 0.5 * sin(around * 2.0 + uTime * speed + hash(band + 7.0) * 6.283), 5.0);
  float climb = pow(0.5 + 0.5 * sin(aPos.y * 7.0 - uTime * 4.5), 10.0);
  glow += uThink * mix(climb * 0.55, streak * 1.1, head);
  lift += uThink * head * streak * 0.035 * (0.5 + aSeed.z);

  float lat = smoothstep(0.9, 1.0, abs(sin(hy * 22.0)));
  float lon = smoothstep(0.9, 1.0, abs(sin(around * 4.0 + uTime * 0.5)));
  glow += uGrid * max(lat, lon) * mix(0.35, 1.0, head) * 0.9;

  float row = floor(aPos.y * 14.0);
  float inked = step(fract(aPos.y * 14.0), 0.3) * step(0.12, hash(row + 3.0));
  float belowChin = CHIN - aPos.y;
  float pageHalf = max(
    0.4 * smoothstep(0.1, -0.05, belowChin),
    clamp(0.16 + (belowChin - 0.1) * 1.9, 0.2, 1.0)
  );
  float across = mix(aPos.x / (pageHalf * 1.8), around / 3.7, head) + 0.5;
  float text = inked * step(0.0, across) * step(across, 0.7 + 0.3 * hash(row));
  float page = mix(front, smoothstep(-0.45, 0.0, n0.z), head);
  float pass = min(fract(uTime * 0.28) / 0.6, 1.0);
  float beamY = 1.15 - pass * 2.4;
  float beam = exp(-pow((aPos.y - beamY) * 14.0, 2.0));
  float ink = mix(0.62, 0.34, head);
  glow += uRows * page * (text * smoothstep(beamY, beamY + 0.05, aPos.y) * ink + beam * 0.5);

  float cell = aPos.x * 8.0 + 0.5;
  float level = -1.0 + (0.45 + 0.55 * (0.5 + 0.5 * sin(uTime * 1.6 + hash(floor(cell)) * 6.283))) * 2.0;
  float inColumn = step(0.18, fract(cell));
  float cap = exp(-pow((aPos.y - level) * 18.0, 2.0));
  glow += uBars * front * inColumn * (step(aPos.y, level) * 0.4 + cap * 0.9);

  float heard = distance(vec3(abs(aPos.x), aPos.yz), vec3(0.34, CHIN + 0.5, 0.0));
  float spread = pow(0.5 + 0.5 * sin(heard * 26.0 - uTime * 6.0), 4.0) * exp(-heard * 0.9);
  float entry = exp(-heard * heard * 40.0);
  glow += uVoice * (spread * (1.1 + uLevel * 1.5) + entry * (0.4 + uLevel * 0.9));
  lift += uVoice * spread * uLevel * 0.08;

  float blinkAt = fract(uTime * 0.23);
  float shut = smoothstep(0.0, 0.03, blinkAt) * (1.0 - smoothstep(0.03, 0.09, blinkAt));
  float open = uEyes * (1.0 - 0.93 * shut);
  float stop = floor(fract(uTime * 0.42) * 5.0) / 4.0;
  float gaze = (stop - 0.5) * 0.05 * uEyes;
  vec3 home = aPos;
  if (isEye > 0.5) {
    home.y = EYE.y + (home.y - EYE.y) * open;
    home.x += gaze;
  }
  float eyeSide = sign(aPos.x - gaze + 0.0001);
  vec2 fromEye = vec2(abs(aPos.x - gaze) - EYE.x, aPos.y - EYE.y);
  vec2 eyeSq = EYE_HALF * EYE_HALF;
  float halo = exp(-(fromEye.x * fromEye.x / (3.2 * eyeSq.x) + fromEye.y * fromEye.y / (10.0 * eyeSq.y)));
  float drawn = open * exp(-(fromEye.x * fromEye.x / (2.0 * eyeSq.x) + fromEye.y * fromEye.y / (4.4 * eyeSq.y))) * front * head * surface;
  float lineX = clamp(fromEye.x, -EYE_HALF.x * 0.8, EYE_HALF.x * 0.8);
  float outer = smoothstep(EYE.x - 1.7 * EYE_HALF.x, EYE.x - 0.9 * EYE_HALF.x, abs(aPos.x - gaze));
  float bridge = exp(-(aPos.x * aPos.x / (0.5 * EYE.x * EYE.x) + fromEye.y * fromEye.y / (14.0 * eyeSq.y)));
  home.x += eyeSide * (lineX - fromEye.x) * drawn * 0.55 * outer;
  home.y -= fromEye.y * drawn * 0.55 * outer;
  glow += drawn * 0.7 + open * (halo * 0.45 + bridge * 0.22) * front * head * surface;
  lift -= open * halo * outer * front * head * 0.03;
  vec2 inEye = vec2(abs(aPos.x) - EYE.x, aPos.y - EYE.y) / EYE_HALF;
  float core = exp(-(inEye.x * inEye.x * 1.1 + inEye.y * inEye.y * 2.6));

  float spoken = step(0.0, uMouth.x);
  float babble = abs(sin(uTime * 7.0) * sin(uTime * 2.3 + 1.0)) * (0.6 + 0.4 * sin(uTime * 13.0));
  float mouthHalf = mix(0.21, 0.085 * mix(1.0, uMouth.y, 0.35), spoken);
  float mouthX = aPos.x / mouthHalf;
  float lips = max(0.0, 1.0 - abs(mouthX));
  float waveform = (0.01 + 0.075 * babble * abs(sin(aPos.x * 46.0 + uTime * 9.0))) * lips;
  float slit = (0.005 + 0.024 * max(uMouth.x, 0.0)) * max(0.0, 1.0 - mouthX * mouthX);
  float wave = mix(waveform, slit, spoken);
  float mouthY = abs(aPos.y - (CHIN + 0.3));
  glow += uSpeak * step(mouthY, wave) * front * surface * mix(1.3, 0.6, spoken);

  float slice = floor(aPos.y * 16.0);
  float beat = floor(uTime * 7.0);
  float slip = (hash(slice + beat * 1.7) - 0.5) * step(0.72, hash(slice * 3.1 + beat));
  home.x += uGlitch * slip * 0.22 * surface;
  glow += uGlitch * abs(slip) * 0.9;

  home *= 1.0 + uSleep * 0.012 * sin(uTime * 1.2);

  float leaving = uShed * step(aSeed.x, 0.32) * head * surface * smoothstep(0.1, 0.3, abs(aPos.x));
  float trip = fract(uTime * 0.25 + aSeed.y);
  home += leaving * 0.9 * vec3(
    sign(aPos.x) * trip * (0.5 + aSeed.z),
    trip * trip * 0.35 + (aSeed.z - 0.5) * trip * 0.3,
    (aSeed.x - 0.16) * trip
  );
  glow += leaving * (1.0 - trip) * 0.6;
  float fade = 1.0 - leaving * trip;

  float isDisc = step(0.5, uHaloStyle) * step(uHaloStyle, 1.5);
  float isComet = step(1.5, uHaloStyle) * step(uHaloStyle, 2.5);
  float isCrown = step(2.5, uHaloStyle);
  float ringTip = 0.22 - 0.02 * isDisc - 0.14 * isCrown;
  float ringSwing = uTime * (0.45 - 0.15 * isDisc - 0.2 * isComet - 0.15 * isCrown);
  vec3 ringAxis = vec3(sin(ringTip) * cos(ringSwing), cos(ringTip), sin(ringTip) * sin(ringSwing));
  vec3 ringU = normalize(cross(vec3(0.0, 1.0, 0.0), ringAxis));
  vec3 ringV = cross(ringAxis, ringU);
  vec3 ringC = vec3(0.0, CHIN + 1.17 + 0.04 * isDisc + 0.03 * isCrown + 0.015 * sin(uTime * 0.9), 0.0);
  float ringR = uHalo * (0.42 + 0.08 * isDisc - 0.15 * isCrown);
  float ringHalf = 0.016 + 0.08 * isDisc - 0.004 * isCrown;   // half the band's width
  float cometSpeed = 0.32;

  vec3 fromRing = aPos - ringC;
  float off = dot(fromRing, ringAxis);
  vec3 inPlane = fromRing - off * ringAxis;
  float gap = max(abs(length(inPlane) - ringR) - ringHalf, 0.0);
  float shine = exp(-(gap * gap + off * off) / 0.03);
  float castTail = pow(fract(atan(dot(inPlane, ringV), dot(inPlane, ringU)) / 6.283 - uTime * cometSpeed), 2.5);
  glow += uHalo * surface * shine * mix(0.45, 1.3 * castTail, isComet);

  float trail = 0.0;
  if (isRing > 0.5) {
    float angle = aSeed.x * 6.283;
    float across = aSeed.y * 2.0 - 1.0;              // -1 inner edge, 1 outer
    float run = fract(aSeed.x - uTime * cometSpeed);
    float tail = pow(run, 2.5);
    float width = ringHalf * mix(1.0, (0.25 + 1.5 * tail) * sqrt(smoothstep(1.0, 0.965, run)), isComet);
    float radius = ringR + uHalo * across * width;
    home = ringC
      + radius * (cos(angle) * ringU + sin(angle) * ringV)
      + ringAxis * (aSeed.z - 0.5) * 0.008;

    float body = 1.0 - across * across;
    float band = body * (0.7 + 0.2 * sin(angle - uTime * 1.1));
    float groove = smoothstep(-0.2, 0.3, sin(across * 11.0 + 1.0));
    float disc = (0.05 + 0.17 * groove) * (1.0 - 0.45 * aSeed.y) * smoothstep(1.0, 0.8, abs(across));
    float comet = body * (0.04 + 1.5 * tail);
    float crown = body * (0.8 + 0.15 * sin(uTime * 1.6));
    trail = uHalo * mix(mix(mix(band, disc, isDisc), comet, isComet), crown, isCrown);

    vec2 inHead = vec2(home.x / 0.48, (home.y - CHIN - 0.52) / 0.56);
    float hidden = smoothstep(0.02, -0.06, home.z) * smoothstep(1.0, 0.86, dot(inHead, inHead));
    trail *= (1.0 - hidden) * mix(0.55, 1.0, smoothstep(-0.3, 0.2, home.z));
  }

  float side = aArm.z;
  float sx = 1.0 - 2.0 * side;
  vec4 armA = mix(uArmA0, uArmA1, side);
  vec4 armB = mix(uArmB0, uArmB1, side);
  vec4 armC = mix(uArmC0, uArmC1, side);
  vec4 armR = mix(uRect0, uRect1, side);
  vec2 shoulder = turn(vec3(sx * 0.8, CHIN - 0.66, 0.0), uBody).xy;
  vec2 restHand = shoulder + vec2(sx * 0.12, -1.1);
  vec2 hand = mix(restHand, armA.xy, armA.z);
  vec2 limb = hand - shoulder;
  float reachLen = max(length(limb), 0.0001);
  vec2 outward = vec2(-limb.y, limb.x) / reachLen * sx;
  vec2 elbow = (shoulder + hand) * 0.5 + outward * mix(0.06, armA.w, armA.z) * reachLen;
  float along = aArm.x;
  vec2 spine = mix(mix(shoulder, elbow, along), mix(elbow, hand, along), along);
  vec2 heading = normalize(mix(elbow - shoulder, hand - elbow, along) + 0.00001);
  vec2 sideways = vec2(-heading.y, heading.x);
  float phi = aArm.y * 6.283;
  float girth = mix(0.075, 0.05, along);
  vec3 tubeP = vec3(spine + sideways * cos(phi) * girth, 0.05 + sin(phi) * girth);
  vec3 tubeN = vec3(sideways * cos(phi), sin(phi));

  vec3 knotDir = normalize(aSeed - 0.5 + 0.0001);
  vec3 knot = knotDir * 0.05 * pow(aArm.y, 0.33);
  vec2 handP = hand + knot.xy;
  float dusty = step(0.45, aSeed.x) * armC.x;
  float lineW = smoothstep(along * 0.5, along * 0.5 + 0.5, armB.z) * (1.0 - dusty);
  vec2 run = armB.xy - hand;
  vec2 runN = vec2(-run.y, run.x) / max(length(run), 0.0001);
  float glowGrain = step(aSeed.z, 0.25);
  vec2 lineP = hand + run * along + runN * (aArm.y - 0.5) * uPx * mix(2.2, 16.0, glowGrain);
  float ringW = smoothstep(along * 0.6, along * 0.6 + 0.4, armB.w);
  vec2 ringP = roundRect(along + 0.01 * sin(uTime * 0.6), armR, 10.0 * uPx)
    + (vec2(aArm.y, aSeed.z) - 0.5) * uPx * 4.0;
  float age = fract(uTime * 1.3 + aSeed.y * 5.0);
  vec2 puff = (vec2(aSeed.z, aArm.y) - 0.5) * 2.0;
  vec2 dustP = hand + (puff * 14.0 + vec2(-22.0, 12.0) * age) * age * uPx;
  vec2 extP = mix(mix(handP, lineP, lineW), ringP, ringW);
  extP = mix(extP, dustP, dusty);

  vec3 drift = vec3(
    sin(uTime * (0.5 + aSeed.x) + aSeed.y * 6.283),
    cos(uTime * (0.4 + aSeed.y) + aSeed.z * 6.283),
    sin(uTime * (0.45 + aSeed.z) + aSeed.x * 6.283)
  );
  vec3 p = home + (drift * 0.007 + n0 * lift) * surface;

  float bend = smoothstep(-0.05, 0.3, hy);
  vec3 pivot = vec3(0.0, CHIN + 0.02, 0.0);
  p = turn(p - pivot, uHead * bend);
  vec3 n = turn(n0, uHead * bend);
  float cr = cos(uRoll * bend);
  float sr = sin(uRoll * bend);
  p = vec3(cr * p.x - sr * p.y, sr * p.x + cr * p.y, p.z) + pivot;
  n = vec3(cr * n.x - sr * n.y, sr * n.x + cr * n.y, n.z);
  p = turn(p, uBody);
  n = turn(n, uBody);

  vec3 limbP = mix(tubeP + vec3(drift.xy * 0.004, 0.0), vec3(extP, knot.z * (1.0 - max(lineW, ringW))), isHand) + aPos;
  p = mix(p, limbP, isLimb);
  n = mix(n, mix(tubeN, knotDir, isHand), isLimb);

  const float FILLET_X = 0.4;
  const float FILLET_Y = 0.26;
  const float BUST_HALF = 1.1;
  float filletU = clamp(1.0 - (p.y - HUG_CUT) / FILLET_Y, 0.0, 1.0);
  float flare = FILLET_X * (1.0 - sqrt(1.0 - filletU * filletU));
  p.x *= 1.0 + flare / BUST_HALF * surface * (1.0 - isLimb) * uHugOn.x;

  float persp = CAMERA / (CAMERA - p.z);
  vec2 screen = p.xy * persp;

  float hugPick = fract(aSeed.x * 17.3 + aSeed.y * 5.1);
  float hugGrain = surface * max(step(aPos.y, HUG_CUT - HUG_SINK), step(hugPick, 0.26));
  vec2 hugMid = vec2(uHug.x + uHug.z, uHug.y + uHug.w) * 0.5;
  vec2 hugHalf = max(vec2(uHug.z - uHug.x, uHug.y - uHug.w) * 0.5, vec2(0.0001));
  float hugK = min(uHugFlow.z, min(hugHalf.x, hugHalf.y));
  float hugPer = 4.0 * (hugHalf.x - hugK) + 4.0 * (hugHalf.y - hugK) + 6.2832 * hugK;
  float hugTop = ((hugHalf.y - hugK) + 1.5708 * hugK + (hugHalf.x - hugK)) / hugPer;
  float hugTurn = fract(aSeed.y * 3.7 + aSeed.z);
  float hugGo = clamp(uHugOn.x * 1.6 - hugTurn * 0.6, 0.0, 1.0);
  float hugSide = mix(-1.0, 1.0, step(0.0, aPos.x));
  float hugFrom = clamp(abs(aPos.x) / (hugPer * 0.5), 0.0, 1.0);
  float hugTo = fract(abs(aSeed.x - 0.5) * 2.0 + uHugFlow.y * 0.016);
  float hugFar = mix(hugFrom, hugTo, smoothstep(0.25, 1.0, hugGo));
  float hugW = hugGrain * smoothstep(0.0, 0.3, hugGo);
  float hugSoft = step(aSeed.z, 0.4);
  vec2 hugJit = vec2(sin(aSeed.y * 91.7), cos(aSeed.y * 57.3)) * fract(aSeed.z * 7.31);
  vec2 hugP = roundRect(hugTop + hugSide * hugFar * 0.5, uHug, uHugFlow.z);
  vec2 hugQ = (hugP - hugMid) / hugHalf;
  float hugUpright = step(abs(hugQ.y), abs(hugQ.x));
  vec2 hugIn = -mix(vec2(0.0, sign(hugQ.y)), vec2(sign(hugQ.x), 0.0), hugUpright);
  hugIn *= mix(1.0, 0.0, (1.0 - hugUpright) * step(0.0, hugQ.y));
  float hugDeep = fract(aSeed.z * 23.7);
  hugDeep *= hugDeep;
  hugP += (hugJit * mix(1.4, mix(3.5, 7.0, uHugFlow.x), hugSoft) + drift.xy * 1.2 * uHugFlow.x
    + hugIn * hugSoft * hugDeep * mix(16.0, 24.0, uHugFlow.x)) * uPx;
  float scanW = uHugOn.y * step(0.84, aSeed.z);
  float scanWake = step(aSeed.y, 0.45) * fract(aSeed.y * 13.7);
  vec2 scanP = vec2(mix(uHug.x, uHug.z, fract(aSeed.x * 3.0 + aSeed.y)), uHugOn.z)
    + vec2(0.0, (hugJit.y * 1.2 + scanWake * 30.0) * uPx);
  hugP = mix(hugP, scanP, scanW);
  screen = mix(screen, hugP, hugW);

  vec2 away = screen - uPointer.xy;
  float near = exp(-dot(away, away) * 14.0) * uPointer.z * (1.0 - isLimb);
  screen += normalize(away + 0.0001) * near * 0.09;

  gl_Position = vec4(uCenter + screen * uScale, 0.0, 1.0);

  vec3 toCamera = normalize(vec3(-p.xy, CAMERA - p.z));
  float facing = dot(n, toCamera);
  float rim = pow(1.0 - clamp(abs(facing), 0.0, 1.0), 2.4);
  float key = max(dot(n, normalize(vec3(-0.5, 0.8, 0.55))), 0.0);
  float bounce = max(dot(n, normalize(vec3(0.0, -0.85, 0.5))), 0.0);
  float light = 0.07 + 0.45 * key * key + 1.1 * rim + 0.7 * pow(bounce, 3.0);
  light *= 1.0 - 0.3 * max(max(uGrid, uRows), max(uBars, max(uThink, max(uVoice, uEyes))));
  light += glow + near * 0.45;
  light = mix(light, 0.8 * open * core, isEye);
  light *= mix(1.0, 0.3 + 0.14 * sin(uTime * 1.2), uSleep);
  light *= fade;
  light *= mix(0.1, 1.0, smoothstep(-0.2, 0.15, facing));
  float hemY = mix(aPos.y, mix(tubeP.y, hand.y, isHand), isLimb);
  float hem = smoothstep(-1.0, -0.3, hemY);
  hem = mix(hem, smoothstep(-0.92, -0.62, hemY), uRows);
  float heldDepth = (HUG_CUT - p.y) / HUG_SINK;
  float heldOval = length(vec2(p.x / (BUST_HALF + FILLET_X), max(heldDepth, 0.0)));
  float heldHem = mix(mix(0.6, 1.0, smoothstep(HUG_CUT, HUG_CUT + 0.3, hemY)),
    0.6 * (1.0 - smoothstep(0.15, 1.0, heldOval)), step(0.0, heldDepth));
  hem = mix(hem, max(hem * step(heldDepth, 0.0), heldHem), uHugOn.x * surface);
  float reaching = smoothstep(0.0, 0.25, armA.z);
  light *= mix(hem, mix(hem, 1.0, armA.z) * reaching, isLimb);
  light *= 0.85 + 0.15 * sin(uTime * 1.3 + aSeed.x * 40.0);
  light = mix(light, trail, isRing);
  light *= mix(uDensity, 1.0, isHand);
  float lineLight = mix(0.85, 0.16, glowGrain);
  float ringLight = 0.42 + 0.2 * sin(uTime * 2.2 + along * 18.0);
  float handLight = mix(light * 0.22, mix(lineLight, ringLight, ringW), max(lineW, ringW));
  handLight = mix(handLight, (1.0 - age) * 0.75, dusty);
  light = mix(light, handLight, isHand);

  float hugDense = clamp(hugPer / uPx / 2400.0, 0.3, 1.8) * uHugGain;
  float hugLight = (0.3 + 0.18 * uHugFlow.x * sin(hugFar * 16.0 - uHugFlow.y * 2.2)) * mix(1.0, 0.3 * (1.0 - hugDeep), hugSoft) * hugDense;
  hugLight *= mix(1.0, smoothstep(0.0, 0.05, hugTo) * smoothstep(1.0, 0.95, hugTo), uHugFlow.x);
  hugLight = mix(0.5, hugLight, smoothstep(0.5, 1.0, hugGo));
  hugLight = mix(hugLight, mix(0.5, 0.16 * (1.0 - scanWake), step(0.001, scanWake)), scanW);
  float hugUnder = (1.0 - hugUpright) * step(0.0, hugQ.y)
    * smoothstep(BUST_HALF + FILLET_X + 0.1, BUST_HALF - 0.1, abs(hugP.x)) * (1.0 - scanW);
  hugLight *= 1.0 - 0.85 * hugUnder;
  light = mix(light, hugLight, hugW);

  float inside = step(uOcc.x, screen.x) * step(screen.x, uOcc.z) * step(uOcc.w, screen.y) * step(screen.y, uOcc.y);
  vec4 core4 = uOcc + vec4(uOccOn.y, -uOccOn.y, -uOccOn.y, uOccOn.y);
  float deep = step(core4.x, screen.x) * step(screen.x, core4.z) * step(core4.w, screen.y) * step(screen.y, core4.y);
  light *= 1.0 - mix(inside * uOccOn.x * (1.0 - hugW), deep * armC.z, isLimb);

  vColor = mix(vec3(1.0), vec3(1.0, 0.72, 0.44), armC.y * isHand);

  float bodySize = max(1.0, uSize * (0.8 + 0.7 * light) * persp * (0.75 + 0.5 * aSeed.y) * (1.0 + isRing * (1.0 + 3.0 * isDisc)));
  float fxSize = uDpr * (1.0 + 0.8 * aSeed.y);
  gl_PointSize = mix(bodySize, max(bodySize, fxSize), isHand * max(max(lineW, ringW), dusty));
  gl_PointSize = mix(gl_PointSize, fxSize, hugW);
  vAlpha = clamp(light, 0.0, 1.0);
}
`,on=`
precision mediump float;
varying float vAlpha;
varying vec3 vColor;

void main() {
  float d = length(gl_PointCoord - 0.5);
  float a = smoothstep(0.5, 0.25, d) * vAlpha;
  gl_FragColor = vec4(vColor * a, a);
}
`,lt={listening:"uListen",thinking:"uThink",research:"uGrid",review:"uRows",analyse:"uBars",voice:"uVoice",reading:"uEyes",halo:"uHalo",speaking:"uSpeak",error:"uGlitch",asleep:"uSleep",streaming:"uShed"},ct={listening:{yaw:0,pitch:.16,roll:0,follow:.5},thinking:{yaw:.34,pitch:-.16,roll:0,follow:.15},voice:{yaw:0,pitch:.05,roll:.12,follow:.2},reading:{yaw:0,pitch:.1,roll:0,follow:.45},halo:{yaw:0,pitch:-.06,roll:0,follow:.6},error:{yaw:0,pitch:.04,roll:-.1,follow:.3},asleep:{yaw:0,pitch:.34,roll:.1,follow:0},streaming:{yaw:.25,pitch:-.04,roll:0,follow:.3}},ut={yaw:0,pitch:0,roll:0,follow:1};function dt(e,o,c){const f=e.createShader(o);return f?(e.shaderSource(f,c),e.compileShader(f),e.getShaderParameter(f,e.COMPILE_STATUS)?f:null):null}const ye=(e,o,c)=>Math.min(c,Math.max(o,e));function sn(e,{reduced:o,pointer:c,level:f,rig:g,mouth:R,density:S}){const n=e.getContext("webgl",{alpha:!0,antialias:!1,premultipliedAlpha:!0});if(!n)return null;const k=dt(n,n.VERTEX_SHADER,an),C=dt(n,n.FRAGMENT_SHADER,on),u=n.createProgram();if(!k||!C||!u||(n.attachShader(u,k),n.attachShader(u,C),n.linkProgram(u),!n.getProgramParameter(u,n.LINK_STATUS)))return null;n.useProgram(u);const w=S??(window.innerWidth<640?3e4:7e4),m=2400,U=18e3,T=3600,I=5e3,_=2*(T+I),p=w+m+U+_,O=w+m+U,B=Zt(w),K=en(m),y={pos:new Float32Array(p*3),nor:new Float32Array(p*3)};y.pos.set(B.pos),y.pos.set(K.pos,w*3),y.nor.set(B.nor),y.nor.set(K.nor,w*3);for(let i=w+m;i<O;i++)y.pos[i*3+1]=je+.86,y.nor[i*3+1]=1;const v=new Float32Array(p);v.fill(1,w,w+m),v.fill(2,w+m,O);const Y=new Float32Array(p*3);for(let i=0;i<2;i++){const A=O+i*(T+I);for(let N=0;N<T+I;N++){const H=A+N,W=N>=T;v[H]=W?4:3,Y[H*3]=W?(N-T+Math.random())/I:Math.random(),Y[H*3+1]=Math.random(),Y[H*3+2]=i;const F=Math.random()*Math.PI*2;y.nor[H*3]=Math.cos(F),y.nor[H*3+1]=Math.sin(F)}}const P=new Float32Array(p*3),J=new Float32Array(p*3),d=new Float32Array(p*3),x=new Float32Array(p),b=new Float32Array(p*3);for(let i=0;i<p;i++){x[i]=14+Math.random()*26;for(let A=0;A<3;A++)b[i*3+A]=Math.random()}if(J.set(y.nor),o)P.set(y.pos);else for(let i=0;i<p*3;i++)P[i]=(Math.random()-.5)*6;const D=(i,A,N,H=3)=>{const W=n.createBuffer(),F=n.getAttribLocation(u,i);return n.bindBuffer(n.ARRAY_BUFFER,W),n.bufferData(n.ARRAY_BUFFER,A,N),n.enableVertexAttribArray(F),n.vertexAttribPointer(F,H,n.FLOAT,!1,0,0),W},X=D("aPos",P,n.DYNAMIC_DRAW);D("aNor",J,n.STATIC_DRAW),D("aSeed",b,n.STATIC_DRAW),D("aKind",v,n.STATIC_DRAW,1),D("aArm",Y,n.STATIC_DRAW);const z=i=>n.getUniformLocation(u,i),Oe=z("uCenter"),G=z("uScale"),Z=z("uSize"),ee=z("uTime"),ae=z("uBody"),Ae=z("uHead"),De=z("uRoll"),Ue=z("uPointer"),Ie=z("uRipple"),Be=z("uLevel"),qe=z("uMouth"),We=z("uHaloStyle"),ce=["uArmA0","uArmA1","uArmB0","uArmB1","uArmC0","uArmC1","uRect0","uRect1"].map(z),Ye=z("uOcc"),a=z("uOccOn"),r=z("uHug"),l=z("uHugOn"),s=z("uHugFlow");let j=0;const L=z("uHugGain"),M=z("uPx"),E=z("uDpr"),pe=z("uDensity"),ue=Object.keys(lt),Te=ue.map(i=>z(lt[i])),oe=ue.map(()=>0);n.disable(n.DEPTH_TEST),n.enable(n.BLEND),n.blendFunc(n.ONE,n.ONE_MINUS_SRC_ALPHA),n.clearColor(0,0,0,0);let de="idle",$={width:0,height:0,cx:0,cy:0,unit:100},ie=1,me=0,Ee=0,Re=0,Ce=0,ge=1,He=0,ze=0,Ge=0,Ke=0,Xe=0,$e=100,tt=0,Pe=0;const Lt=i=>{const A=Math.exp(-i*7),N=y.pos;for(let ne=0;ne<p;ne++){const Le=x[ne]*i;for(let se=ne*3,_t=se+3;se<_t;se++){const st=(d[se]+(N[se]-P[se])*Le)*A;d[se]=st,P[se]+=st*i}}const H=Math.min(1,i*2.6);ue.forEach((ne,Le)=>{oe[Le]+=((de===ne?1:0)-oe[Le])*H});const W=ct[de]??ut;Ee+=(W.yaw-Ee)*H,Re+=(W.pitch-Re)*H,Ce+=(W.roll-Ce)*H,ge+=(W.follow-ge)*H;const F=de==="voice"?ye(f.current,0,1):0;Pe+=(F-Pe)*Math.min(1,i*(F>Pe?20:6));const{x:V,y:te,on:Q}=c.current,he=e.getBoundingClientRect(),q=(V-he.left-$.cx)/$.unit,Me=-(te-he.top-$.cy)/$.unit;if(Xe+=((Q?1:0)-Xe)*Math.min(1,i*5),Q){const ne=Math.min(1,i*12);Ge+=(q-Ge)*ne,Ke+=(Me-Ke)*ne}const it=Math.min(1,i*3);He+=((Q?ye(q/3.5,-1,1):0)-He)*it,ze+=((Q?ye(-Me/3,-1,1):0)-ze)*it,$e+=i},Nt=()=>{const i=g==null?void 0:g.current;i&&($.cx=i.x,$.cy=i.y,$.unit=Math.max(1,i.u));const{width:A,height:N,cx:H,cy:W,unit:F}=$;n.uniform2f(Oe,H/A*2-1,1-W/N*2),n.uniform2f(G,F*2/A,F*2/N),n.uniform1f(Z,Math.max(1,F*.0052)*ie),n.uniform1f(M,1/F),n.uniform1f(E,ie),n.uniform1f(pe,ye((F/150)**.9,.16,1));const V=Q=>(Q-H)/F,te=Q=>-(Q-W)/F;if(!i){for(const Q of ce)n.uniform4f(Q,0,0,0,0);n.uniform2f(a,0,0),n.uniform3f(l,0,0,0),n.uniform3f(s,0,0,14/F);return}["r","l"].forEach((Q,he)=>{const q=Me=>i[Q+Me]??0;n.uniform4f(ce[he],V(q("Hx")),te(q("Hy")),q("Reach"),q("Bend")),n.uniform4f(ce[2+he],V(q("Ex")),te(q("Ey")),q("Line"),q("Ring")),n.uniform4f(ce[4+he],q("Dust"),q("Warm"),q("Occlude"),0),n.uniform4f(ce[6+he],V(q("RectL")),te(q("RectT")),V(q("RectR")),te(q("RectB")))}),n.uniform4f(Ye,V(i.occL),te(i.occT),V(i.occR),te(i.occB)),n.uniform2f(a,i.occOn,i.occInset/F),n.uniform4f(r,V(i.hugL),te(i.hugT),V(i.hugR),te(i.hugB)),n.uniform3f(l,i.hug,i.hugScan,te(i.hugScanY)),n.uniform3f(s,i.hugFlow??0,j,(i.hugRad??14)/F),n.uniform1f(L,nn)},we=()=>{if(!$.width)return;n.clear(n.COLOR_BUFFER_BIT),Nt(),n.uniform1f(ee,me);const i=g==null?void 0:g.current;n.uniform2f(Ae,Ee+He*.5*ge+((i==null?void 0:i.yaw)??0),Re+ze*.24*ge+((i==null?void 0:i.pitch)??0)),n.uniform2f(ae,He*.12*ge+Math.sin(me*.4)*.05,ze*.05*ge+Math.sin(me*.31)*.02),n.uniform1f(De,Ce+((i==null?void 0:i.roll)??0)),n.uniform1f(Be,Pe);const A=R==null?void 0:R.current;n.uniform2f(qe,A?ye(A.open,0,1):-1,A?A.wide:1),n.uniform3f(Ue,Ge,Ke,Xe),n.uniform2f(Ie,$e,tt),Te.forEach((N,H)=>n.uniform1f(N,oe[H])),n.bindBuffer(n.ARRAY_BUFFER,X),n.bufferSubData(n.ARRAY_BUFFER,0,P),n.drawArrays(n.POINTS,0,p)};let ve=0,Ve=0;const nt=i=>{var N;const A=Math.min(.033,(i-Ve)/1e3);Ve=i,me+=A,j+=A*ye(((N=g==null?void 0:g.current)==null?void 0:N.hugFlow)??0,0,1),Lt(A),we(),ve=requestAnimationFrame(nt)},Ft=()=>{ve||o||(Ve=performance.now(),ve=requestAnimationFrame(nt))},at=()=>{cancelAnimationFrame(ve),ve=0},ot=new IntersectionObserver(([i])=>i.isIntersecting?Ft():at());return ot.observe(e),{setState(i){if(de=i,!o)return;ue.forEach((N,H)=>oe[H]=i===N?1:0);const A=ct[i]??ut;Ee=A.yaw,Re=A.pitch,Ce=A.roll,we()},setHaloStyle(i){n.uniform1f(We,i),o&&we()},ripple(i){o||($e=0,tt=i)},refresh(){we()},pulse(){if(o)return;const i=y.nor;for(let A=0;A<p;A++){const N=.5+Math.random()*1.1;for(let H=A*3,W=H+3;H<W;H++)d[H]+=i[H]*N}},setFrame(i,A,N,H,W){ie=Math.min(window.devicePixelRatio||1,2);const F=Math.max(1,Math.round(i*ie)),V=Math.max(1,Math.round(A*ie));(e.width!==F||e.height!==V)&&(e.width=F,e.height=V,n.viewport(0,0,F,V)),$={width:i,height:A,cx:N,cy:H,unit:W},o&&we()},destroy(){at(),ot.disconnect()}}}const Mt="(prefers-reduced-motion: reduce)";function rn(e){const o=window.matchMedia(Mt);return o.addEventListener("change",e),()=>o.removeEventListener("change",e)}function ln(){return h.useSyncExternalStore(rn,()=>window.matchMedia(Mt).matches,()=>!1)}const cn=2.25;function un({state:e="idle",level:o,followCursor:c=!0,className:f,density:g}){const R=h.useRef(null),S=h.useRef(null),n=h.useRef(null),k=h.useRef({x:0,y:0,on:!1}),C=h.useRef(0),u=ln();h.useEffect(()=>{const m=R.current,U=S.current;if(!m||!U)return;const T=sn(m,{reduced:u,pointer:k,level:C,density:g});if(!T)return;n.current=T,T.setState(e);const I=()=>{const p=m.getBoundingClientRect(),O=U.getBoundingClientRect();!p.width||!p.height||T.setFrame(p.width,p.height,O.left-p.left+O.width/2,O.top-p.top+O.height/2,O.height/cn)},_=new ResizeObserver(I);return _.observe(m),_.observe(U),I(),()=>{_.disconnect(),T.destroy(),n.current=null}},[u,g]),h.useEffect(()=>{var m;(m=n.current)==null||m.setState(e)},[e,u]),h.useEffect(()=>{if(e!=="voice"){C.current=0;return}if(o!==void 0){C.current=o;return}let m=0;const U=performance.now(),T=I=>{const _=(I-U)/1e3,p=Math.max(0,Math.sin(_*1.3))**.4,O=.5+.5*Math.sin(_*17+Math.sin(_*5.3)*2);C.current=.12+.55*p*O,m=requestAnimationFrame(T)};return m=requestAnimationFrame(T),()=>cancelAnimationFrame(m)},[e,o]);const w=c&&e==="idle";return h.useEffect(()=>{w||(k.current={...k.current,on:!1})},[w]),t.jsx("div",{className:`overflow-hidden bg-black ${f??"relative h-[560px] w-full"}`,onPointerMove:m=>{m.pointerType!=="touch"&&(k.current={x:m.clientX,y:m.clientY,on:w})},onPointerLeave:()=>{k.current={...k.current,on:!1}},children:t.jsxs("div",{className:"relative h-full w-full",children:[t.jsx("canvas",{ref:R,"aria-hidden":!0,className:"pointer-events-none absolute inset-0 h-full w-full"}),t.jsx("div",{className:"absolute inset-0 grid place-items-center",children:t.jsx("div",{ref:S,className:"h-[80%] w-full"})})]})})}const ht="ws-agent-thread",ke=()=>{var e;return((e=document.querySelector('meta[name="csrf-token"]'))==null?void 0:e.content)??""},re=()=>Math.random().toString(36).slice(2,10),_e=typeof window<"u"?window.SpeechRecognition||window.webkitSpeechRecognition:void 0,ft="ws-jarvis-voice",pt=typeof navigator<"u"&&/Mac|iPhone|iPad/.test(navigator.platform),mt=typeof navigator<"u"&&(/iPhone|iPad|iPod/.test(navigator.userAgent)||navigator.platform==="MacIntel"&&navigator.maxTouchPoints>1);var bt;const gt=typeof window<"u"&&typeof window.MediaRecorder<"u"&&!!((bt=navigator.mediaDevices)!=null&&bt.getUserMedia),dn="Microphone access is off for this site. To turn it on: tap aA in the address bar → Website Settings → Microphone → Allow. Or open Settings → Apps → Safari → Microphone and choose Allow. Then tap the mic again; no reload needed.",hn="Microphone access is blocked for this site. Click the lock or site icon in the address bar, allow the microphone, then tap the mic again.",yt="I couldn't find a microphone on this device.",fn={off:"",asking:"Waiting for the microphone",listening:"Listening",transcribing:"Transcribing",blocked:"Microphone blocked"};async function xt(e,o){const c=await fetch(e,{method:"POST",credentials:"same-origin",headers:{Accept:"application/json","Content-Type":"application/json","X-CSRF-TOKEN":ke(),"X-Requested-With":"XMLHttpRequest"},body:JSON.stringify(o)}),f=await c.json().catch(()=>({}));if(c.status===429)throw new Error("Give me a few seconds: too many requests in a row.");if(!c.ok&&!f.reply)throw new Error(f.message||"Something went wrong. Try again.");return f}function pn(e){return e.slice(-14).map(o=>{if(o.from==="me")return{role:"user",content:o.text};const c=o.type==="action"?`[card: ${o.proposal.title}${o.proposal.lead?" · "+o.proposal.lead:""}${o.done?o.done.ok?" — confirmed and saved":" — cancelled":" — waiting for confirm"}]`:o.type==="draft"?`[email draft to ${o.draft.to_name||o.draft.lead}: ${o.draft.subject}]`:o.type==="brief"?o.sections.map(f=>f.title+": "+f.items.map(g=>g.title).join("; ")).join(`
`):"";return{role:"assistant",content:[o.text,c].filter(Boolean).join(`
`).slice(0,1500)}}).filter(o=>o.content.trim())}const mn={idle:"Ready",listening:"Listening",voice:"Listening…",thinking:"Thinking",analyse:"Going through your CRM",review:"Writing",speaking:"Answering",error:"Something went wrong"};function gn({config:e}){const[o,c]=h.useState(!1),[f,g]=h.useState(!1),[R,S]=h.useState(""),[n,k]=h.useState(!1),[C,u]=h.useState("idle"),[w,m]=h.useState(()=>{try{return JSON.parse(sessionStorage.getItem(ht)||"[]")}catch{return[]}}),U=h.useRef([]);U.current=w;const T=h.useRef(new Map),I=h.useRef(null),_=h.useRef(null),p=h.useRef(null),O=Dt(),[B,K]=h.useState(()=>{try{return localStorage.getItem(ft)==="1"}catch{return!1}}),[y,v]=h.useState("off"),Y=y==="listening"||y==="asking",P=h.useRef(null),J=h.useRef(null),d=!!e.transcribeUrl&&gt&&(mt||!_e),x=d||!!_e,b=h.useRef(null),D=h.useRef(!1),X=h.useCallback(()=>{var a,r;(a=b.current)==null||a.pause(),b.current=null;try{(r=window.speechSynthesis)==null||r.cancel()}catch{}},[]),z=h.useCallback(async a=>{const r=a.replace(/\s+/g," ").trim().slice(0,900);if(!r)return;X();const l=()=>u(s=>s==="speaking"?"idle":s);u("speaking");try{if(e.speakUrl&&e.voice){const L=await fetch(e.speakUrl,{method:"POST",credentials:"same-origin",headers:{"Content-Type":"application/json","X-CSRF-TOKEN":ke(),"X-Requested-With":"XMLHttpRequest"},body:JSON.stringify({text:r})});if(L.status===200){const M=URL.createObjectURL(await L.blob()),E=new Audio(M);b.current=E,E.onended=()=>{URL.revokeObjectURL(M),l()},E.onerror=l,await E.play();return}}if(!window.speechSynthesis){l();return}const s=new SpeechSynthesisUtterance(r);s.rate=1.04;const j=window.speechSynthesis.getVoices().find(L=>/en[-_]US/i.test(L.lang)&&/Samantha|Google US|Aria|Jenny|Natural/i.test(L.name));j&&(s.voice=j),s.onend=l,s.onerror=l,window.speechSynthesis.speak(s)}catch{l()}},[e.speakUrl,e.voice,X]),Oe=()=>K(a=>{const r=!a;try{localStorage.setItem(ft,r?"1":"0")}catch{}return r||(X(),u("idle")),r});h.useEffect(()=>{try{sessionStorage.setItem(ht,JSON.stringify(w.slice(-30)))}catch{}},[w]),h.useEffect(()=>{var a;(a=I.current)==null||a.scrollTo({top:I.current.scrollHeight,behavior:O?"auto":"smooth"})},[w,n,O]),h.useEffect(()=>{const a=l=>{(l.metaKey||l.ctrlKey)&&!l.shiftKey&&l.key.toLowerCase()==="j"?(l.preventDefault(),c(s=>!s)):l.key==="Escape"&&o&&c(!1)};window.addEventListener("keydown",a);const r=()=>c(!0);return window.addEventListener("ws-agent-open",r),()=>{window.removeEventListener("keydown",a),window.removeEventListener("ws-agent-open",r)}},[o]),h.useEffect(()=>{if(o){g(!0);try{localStorage.setItem("ws-jarvis-met","1")}catch{}requestAnimationFrame(()=>{var a;return(a=_.current)==null?void 0:a.focus()})}else X(),ae(!0)},[o,X]);const G=(a,r)=>{p.current&&clearTimeout(p.current),u(a),p.current=setTimeout(()=>u("idle"),r)},Z=async(a,r="ask")=>{if(n)return;const l=a.trim();if(!(r==="ask"&&!l)){m(s=>[...s,{id:re(),from:"me",text:r==="brief"?"What needs my attention?":l}]),S(""),k(!0),p.current&&clearTimeout(p.current),u(r==="brief"||/attention|brief|focus|today|priorit/i.test(l)?"analyse":/email|draft|write/i.test(l)?"review":"thinking");try{const s=r==="brief"?await xt(e.briefUrl,{}):await xt(e.askUrl,{message:l,history:pn(U.current),page:{path:location.pathname,title:document.title}}),j={id:re(),from:"agent",text:String(s.reply||"")};if(s.type==="agent"){const M=(Array.isArray(s.cards)?s.cards:[]).map(E=>E.type==="action"&&E.proposal?{id:re(),from:"agent",type:"action",text:"",proposal:E.proposal,group:j.id}:E.type==="draft"&&E.draft?{id:re(),from:"agent",type:"draft",text:"",draft:E.draft}:{id:re(),from:"agent",type:"brief",text:"",sections:E.sections||[]});m(E=>[...E,{...j,type:"answer",steps:Array.isArray(s.steps)?s.steps:[]},...M]),(B||D.current)&&j.text?z(j.text):G("speaking",2400),D.current=!1;return}const L=s.type==="brief"?{...j,type:"brief",sections:s.sections||[]}:s.type==="draft"?{...j,type:"draft",draft:s.draft}:s.type==="task"?{...j,type:"task",task:s.task}:s.type==="action"&&s.proposal?{...j,type:"action",proposal:s.proposal}:{...j,type:s.type==="error"?"error":"answer"};m(M=>[...M,L]),(B||D.current)&&s.type!=="error"&&L.text?z(L.text):G(s.type==="error"?"error":"speaking",s.type==="error"?2600:2400),D.current=!1}catch(s){m(j=>[...j,{id:re(),from:"agent",type:"error",text:s instanceof Error?s.message:"Something went wrong."}]),G("error",2600)}finally{k(!1)}}},ee=(a,r="error")=>m(l=>[...l,{id:re(),from:"agent",type:r,text:a}]),ae=(a=!1)=>{var l;const r=J.current;if(r){if(r.timers.forEach(s=>clearTimeout(s)),a&&(r.rec.ondataavailable=null),r.rec.state!=="inactive")try{r.rec.stop()}catch{}r.stream.getTracks().forEach(s=>s.stop()),(l=r.ctx)==null||l.close().catch(()=>{}),J.current=null,a&&(v("off"),u("idle"))}if(P.current){const s=P.current;P.current=null;try{a?s.abort():s.stop()}catch{}a&&(v("off"),u("idle"))}},Ae=()=>{ae(!0),v("blocked"),ee(mt?dn:hn),G("error",2600),setTimeout(()=>v(a=>a==="blocked"?"off":a),6e3)},De=async a=>{if(!a.size){v("off"),u("idle");return}v("transcribing"),u("thinking");try{const r=new FormData,l=a.type.includes("webm")?"webm":a.type.includes("ogg")?"ogg":"m4a";r.append("audio",a,"jarvis."+l),r.append("language",(navigator.language||"en").slice(0,2));const s=await fetch(e.transcribeUrl,{method:"POST",credentials:"same-origin",headers:{Accept:"application/json","X-CSRF-TOKEN":ke(),"X-Requested-With":"XMLHttpRequest"},body:r}),j=await s.json().catch(()=>({}));if(v("off"),!s.ok){ee(j.message||"I couldn't make out the recording. Try again, or type it."),G("error",2600);return}const L=String(j.text||"").trim();if(!L){ee("I didn't catch anything. Tap the mic and try again, a little closer.","answer"),u("idle");return}D.current=!0,Z(L)}catch{v("off"),ee("I couldn't reach the server to transcribe that. Check the connection and try again."),G("error",2600)}},Ue=async()=>{v("asking"),u("voice");let a;try{a=await navigator.mediaDevices.getUserMedia({audio:{echoCancellation:!0,noiseSuppression:!0}})}catch(M){const E=M==null?void 0:M.name;E==="NotAllowedError"||E==="SecurityError"?Ae():(v("off"),ee(E==="NotFoundError"?yt:"The microphone didn't start. Close other apps using it and try again."),G("error",2600));return}const r=["audio/mp4","audio/webm;codecs=opus","audio/webm","audio/ogg"].find(M=>{var E;return(E=MediaRecorder.isTypeSupported)==null?void 0:E.call(MediaRecorder,M)});let l;try{l=r?new MediaRecorder(a,{mimeType:r}):new MediaRecorder(a)}catch{a.getTracks().forEach(M=>M.stop()),v("off"),ee("This browser can't record audio. Type your message instead."),G("error",2600);return}const s=[];l.ondataavailable=M=>{var E;(E=M.data)!=null&&E.size&&s.push(M.data)},l.onstop=()=>{l.ondataavailable&&De(new Blob(s,{type:l.mimeType||r||"audio/mp4"}))};const j=[window.setTimeout(()=>ae(),3e4)],L={rec:l,stream:a,timers:j};J.current=L;try{const M=window.AudioContext||window.webkitAudioContext,E=new M;L.ctx=E;const pe=E.createAnalyser();pe.fftSize=1024,E.createMediaStreamSource(a).connect(pe);const ue=new Uint8Array(pe.fftSize);let Te=!1,oe=0;const de=()=>{if(J.current!==L)return;pe.getByteTimeDomainData(ue);let $=0;for(const me of ue)$=Math.max($,Math.abs(me-128));const ie=performance.now();if($>18)Te=!0,oe=ie;else if(Te&&ie-oe>1600){ae();return}j.push(window.setTimeout(de,120))};oe=performance.now(),de()}catch{}l.start(),v("listening")},Ie=()=>{if(y==="transcribing"||y==="asking")return;if(Y){ae();return}if(X(),d){Ue();return}if(!_e)return;const a=new _e;a.lang=navigator.language||"en-US",a.interimResults=!0,a.continuous=!1;let r="",l=!1;a.onresult=s=>{r=Array.from(s.results).map(j=>{var L;return((L=j[0])==null?void 0:L.transcript)??""}).join(" ").trim(),S(r)},a.onerror=s=>{if(l=!0,P.current=null,s.error==="not-allowed"||s.error==="service-not-allowed"){Ae();return}v("off"),u("idle"),s.error==="audio-capture"?ee(yt):s.error==="network"&&ee("Speech recognition needs a connection. Try again, or type it.")},a.onend=()=>{P.current=null,!l&&(v("off"),r?(D.current=!0,Z(r)):u("idle"))},P.current=a,v("listening"),u("voice"),window.setTimeout(()=>{P.current===a&&!r&&(l=!0,ae(!0),ee(e.transcribeUrl&&gt?"I didn't hear anything. Tap the mic and try again.":"Voice input isn't responding in this browser. Type your message instead.","answer"))},12e3);try{a.start()}catch{P.current=null,v("off"),u("idle")}},Be=a=>{S(a),!n&&(p.current&&clearTimeout(p.current),u(a.trim()?"listening":"idle"))},qe=async(a,r)=>{var l;if(!e.actUrl)return"Changes aren't available here.";u("thinking");try{const s=await fetch(e.actUrl,{method:"POST",credentials:"same-origin",headers:{Accept:"application/json","Content-Type":"application/json","X-CSRF-TOKEN":ke(),"X-Requested-With":"XMLHttpRequest"},body:JSON.stringify({action:a.proposal.action,organization_id:a.proposal.organization_id,fields:r})}),j=await s.json().catch(()=>({}));return s.ok?(m(L=>L.map(M=>M.id===a.id?{...M,done:{ok:!0,message:j.message,url:j.url}}:M)),G("speaking",1800),B&&z(j.message),null):(G("error",2400),(j.errors?(l=Object.values(j.errors)[0])==null?void 0:l[0]:null)||j.message||"That didn't save. Check the details and try again.")}catch{return G("error",2400),"I couldn't reach the CRM. Check the connection and try again."}},We=async a=>{try{if(!(await fetch(e.tasksUrl,{method:"POST",credentials:"same-origin",headers:{Accept:"application/json","Content-Type":"application/json","X-CSRF-TOKEN":ke(),"X-Requested-With":"XMLHttpRequest"},body:JSON.stringify({title:a.task.title,due:a.task.due,organization_id:a.task.organization_id})})).ok)throw new Error;m(l=>l.map(s=>s.id===a.id?{...s,done:"added"}:s)),G("speaking",1200)}catch{m(r=>[...r,{id:re(),from:"agent",type:"error",text:"That task was not added. Try again from the Tasks board."}]),G("error",2600)}},ce=a=>{try{sessionStorage.setItem("ws-agent-draft",JSON.stringify({path:new URL(a.lead_url,location.origin).pathname,to:a.to,subject:a.subject,body:a.body}))}catch{}location.assign(a.lead_url+"#agent-draft")},Ye=[{label:"What needs my attention?",act:()=>Z("","brief")},{label:"Draft a follow-up email…",act:()=>{var a;S("Draft a follow-up email to "),(a=_.current)==null||a.focus()}},{label:"Which deals went quiet?",act:()=>Z("Which deals went quiet this week?")},...e.aiReady?[{label:"Revive my hottest quiet deals",act:()=>Z("Find my 3 hottest deals that went quiet, draft a follow-up for each, and set a follow-up task for Friday.")}]:[],{label:"Log a call…",act:()=>{var a;S("Log a call with "),(a=_.current)==null||a.focus()}},{label:"Remind me to…",act:()=>{var a;S("Remind me tomorrow to "),(a=_.current)==null||a.focus()}}];return t.jsxs(t.Fragment,{children:[t.jsx(Ut,{children:!o&&t.jsxs(rt.button,{type:"button",className:"ws-agent-fab",onClick:()=>c(!0),"aria-label":`Open Jarvis (${pt?"⌘":"Ctrl"}+J)`,title:`Jarvis · ${pt?"⌘":"Ctrl"}+J`,initial:{opacity:0,scale:.6},animate:{opacity:1,scale:1},exit:{opacity:0,scale:.6},transition:{type:"spring",stiffness:380,damping:26},children:[t.jsx("span",{className:"ws-agent-orb","aria-hidden":"true"}),t.jsx(Bt,{size:18,strokeWidth:1.8,"aria-hidden":"true"})]},"agent-fab")}),f&&t.jsxs(rt.section,{className:"ws-agent-panel",role:"dialog","aria-label":"Jarvis","aria-hidden":!o,initial:!1,animate:o?{opacity:1,y:0,scale:1,pointerEvents:"auto"}:{opacity:0,y:24,scale:.96,pointerEvents:"none"},transition:{type:"spring",stiffness:340,damping:30},style:{visibility:o?"visible":"hidden"},children:[t.jsxs("div",{className:"ws-agent-stage",children:[o&&t.jsx(un,{state:C,density:16e3,className:"absolute inset-0"}),t.jsxs("header",{className:"ws-agent-head",children:[t.jsxs("div",{children:[t.jsx("b",{children:"Jarvis"}),t.jsxs("span",{"aria-live":"polite",children:[t.jsx("i",{className:"ws-agent-dot is-"+(y==="blocked"?"error":C)}),fn[y]||(mn[C]??"Working")]})]}),t.jsxs("div",{className:"ws-agent-headbtns",children:[t.jsx("button",{type:"button",onClick:Oe,"aria-pressed":B,"aria-label":B?"Stop reading replies aloud":"Read replies aloud",title:B?"Voice on":"Voice off",children:B?t.jsx($t,{size:16}):t.jsx(Vt,{size:16})}),t.jsx("button",{type:"button",onClick:()=>c(!1),"aria-label":"Close Jarvis",children:t.jsx(St,{size:16})})]})]})]}),t.jsxs("div",{className:"ws-agent-thread",ref:I,children:[!w.length&&t.jsxs("div",{className:"ws-agent-hello",children:[t.jsxs("p",{children:[t.jsxs("b",{children:["Hi ",e.userName.split(" ")[0],", I'm Jarvis."]})," ",e.aiReady?`Give me whole jobs: "find my 3 hottest quiet deals, draft follow-ups and set tasks for Friday." I look things up across your CRM, draft emails for you to review, and prepare changes you confirm. I know which page you're on, and I remember your preferences.`:`I can tell you what needs attention, answer questions like "which deals went quiet this week?", summarize a lead's history, draft emails for you to review, and set up changes that you confirm.`]}),!e.aiReady&&t.jsx("p",{className:"ws-agent-note",children:"Briefings, data questions and changes work now. Email drafts and smarter understanding need the AI model turned on in Settings → BlackSync AI."}),x&&t.jsx("p",{className:"ws-agent-note",children:"Tap the mic to talk to me; turn on the speaker to hear replies."}),t.jsx("p",{className:"ws-agent-note",children:"Nothing is saved until you press Confirm. I never send, delete or spend anything."})]}),w.map(a=>t.jsx("div",{className:"ws-agent-msg is-"+a.from+("type"in a?" is-"+a.type:""),children:a.from==="me"?t.jsx("p",{children:a.text}):t.jsx(yn,{message:a,onDraft:r=>Z(`Draft a follow-up email to ${r}`),onOpenDraft:ce,onAddTask:We,onSkipTask:r=>m(l=>l.map(s=>s.id===r?{...s,done:"skipped"}:s)),onConfirm:qe,onPrompt:r=>Z(r),pending:w.filter(r=>r.from==="agent"&&r.type==="action"&&r.group===a.id&&!r.done).length,onConfirmAll:async()=>{var r;for(const l of U.current)l.from==="agent"&&l.type==="action"&&l.group===a.id&&!l.done&&await((r=T.current.get(l.id))==null?void 0:r())},register:(r,l)=>{l?T.current.set(r,l):T.current.delete(r)},onCancel:r=>m(l=>l.map(s=>s.id===r?{...s,done:{ok:!1,message:"Cancelled. Nothing was changed."}}:s))})},a.id)),n&&t.jsxs("div",{className:"ws-agent-msg is-agent is-typing","aria-label":"Working",children:[t.jsx("span",{}),t.jsx("span",{}),t.jsx("span",{})]})]}),t.jsxs("div",{className:"ws-agent-chips",children:[Ye.map(a=>t.jsx("button",{type:"button",onClick:a.act,disabled:n,children:a.label},a.label)),!!w.length&&t.jsx("button",{type:"button",onClick:()=>{m([]),u("idle")},disabled:n,children:"Clear"})]}),t.jsxs("form",{className:"ws-agent-input",onSubmit:a=>{a.preventDefault(),Z(R)},children:[t.jsx("textarea",{ref:_,rows:1,value:R,maxLength:2e3,placeholder:y==="listening"?"Listening… tap ■ when you're done":y==="transcribing"?"Turning that into text…":"Ask Jarvis, or tell me what to draft…","aria-label":"Message Jarvis",onChange:a=>Be(a.target.value),onBlur:()=>{!n&&C==="listening"&&u("idle")},onKeyDown:a=>{a.key==="Enter"&&!a.shiftKey&&(a.preventDefault(),Z(R))}}),x&&t.jsx("button",{type:"button",className:"ws-agent-mic"+(Y?" is-on":"")+(y==="transcribing"?" is-busy":"")+(y==="blocked"?" is-blocked":""),onClick:Ie,disabled:n||y==="transcribing","aria-pressed":Y,"aria-label":Y?"Stop listening":y==="blocked"?"Microphone blocked: tap to try again":"Talk to Jarvis",children:Y?t.jsx(Xt,{size:14}):y==="blocked"?t.jsx(Yt,{size:16}):t.jsx(Gt,{size:16})}),t.jsx("button",{type:"submit",disabled:n||!R.trim(),"aria-label":"Send to Jarvis",children:t.jsx(It,{size:16})})]})]})]})}function yn({message:e,onDraft:o,onOpenDraft:c,onAddTask:f,onSkipTask:g,onConfirm:R,onCancel:S,onPrompt:n,pending:k=0,onConfirmAll:C,register:u}){const[w,m]=h.useState(e.type==="draft"?e.draft.subject:""),[U,T]=h.useState(e.type==="draft"?e.draft.body:""),[I,_]=h.useState(!1),[p,O]=h.useState(()=>e.type==="action"?Object.fromEntries(e.proposal.fields.map(d=>[d.name,String(d.value??"")])):{}),[B,K]=h.useState(!1),[y,v]=h.useState(null),Y=h.useRef(p);Y.current=p;const P=h.useRef(!1),J=h.useCallback(async()=>{e.type!=="action"||e.done||P.current||e.proposal.fields.some(d=>d.required&&!String(Y.current[d.name]??"").trim())||(P.current=!0,K(!0),v(null),v(await R(e,Y.current)),P.current=!1,K(!1))},[e,R]);if(h.useEffect(()=>{if(!(e.type!=="action"||e.done||!u))return u(e.id,J),()=>u(e.id,null)},[e,u,J]),e.type==="action"){const d=e.proposal,x=d.fields.filter(b=>b.required&&!String(p[b.name]??"").trim()).map(b=>b.label);return e.done?t.jsxs("div",{className:"ws-agent-task",children:[e.text&&t.jsx("p",{children:e.text}),t.jsxs("div",{className:"ws-agent-taskcard"+(e.done.ok?" is-done":" is-cancelled"),children:[e.done.ok?t.jsx(Qe,{size:15}):t.jsx(St,{size:15}),t.jsxs("div",{children:[t.jsxs("b",{children:[d.title,d.lead?" · "+d.lead:""]}),t.jsx("small",{children:e.done.message})]})]}),e.done.ok&&e.done.url&&t.jsx("div",{className:"ws-agent-actions",children:t.jsxs("a",{className:"is-link",href:e.done.url,children:["Open",t.jsx(Je,{size:14})]})})]}):t.jsxs("form",{className:"ws-agent-act","data-group":e.group,onSubmit:b=>{b.preventDefault(),J()},children:[e.text&&t.jsx("p",{children:e.text}),t.jsxs("div",{className:"ws-agent-mail",children:[t.jsxs("div",{children:[t.jsx("span",{children:"Change"}),t.jsx("b",{children:d.title}),d.lead&&(d.lead_url?t.jsx("a",{href:d.lead_url,children:d.lead}):t.jsx("em",{children:d.lead}))]}),d.fields.map(b=>t.jsxs("label",{className:b.type==="textarea"?"is-wide":"",children:[t.jsxs("span",{children:[b.label,b.required?" *":""]}),b.type==="select"?t.jsx("select",{value:p[b.name]??"",onChange:D=>O(X=>({...X,[b.name]:D.target.value})),children:(b.options??[]).map(D=>t.jsx("option",{value:String(D.value),children:D.label},String(D.value)))}):b.type==="textarea"?t.jsx("textarea",{rows:3,value:p[b.name]??"",maxLength:5e3,onChange:D=>O(X=>({...X,[b.name]:D.target.value}))}):t.jsx("input",{type:b.type,inputMode:b.type==="number"?"decimal":void 0,min:b.type==="number"?0:void 0,step:b.type==="number"?"any":void 0,value:p[b.name]??"",maxLength:255,onChange:D=>O(X=>({...X,[b.name]:D.target.value}))})]},b.name))]}),y&&t.jsx("p",{className:"ws-agent-problem",role:"alert",children:y}),t.jsxs("div",{className:"ws-agent-actions",children:[t.jsx("button",{type:"submit",className:"is-primary",disabled:B||!!x.length,title:x.length?"Fill in: "+x.join(", "):void 0,children:B?"Saving…":"Confirm"}),t.jsx("button",{type:"button",onClick:()=>S(e.id),disabled:B,children:"Cancel"})]})]})}if(e.type==="brief")return t.jsxs("div",{className:"ws-agent-brief",children:[e.text&&t.jsx("p",{children:e.text}),e.sections.map(d=>t.jsxs("section",{children:[t.jsxs("h4",{children:[d.title," ",t.jsx("small",{children:d.items.length})]}),t.jsx("ul",{children:d.items.map((x,b)=>t.jsxs("li",{className:x.url?"":"is-plain",children:[x.url?t.jsxs("a",{href:x.url,children:[t.jsx("b",{children:x.title}),t.jsx("small",{children:x.detail})]}):t.jsxs("div",{children:[t.jsx("b",{children:x.title}),t.jsx("small",{children:x.detail})]}),x.prompt?t.jsx("button",{type:"button",className:"ws-agent-do",onClick:()=>n(x.prompt),children:x.prompt_label||"Handle it"}):x.lead_id&&t.jsx("button",{type:"button",onClick:()=>o(x.title),title:"Draft a follow-up email",children:t.jsx(qt,{size:13})}),x.url&&t.jsx(Je,{size:13,"aria-hidden":"true"})]},b))}),d.actions&&d.actions.length>0&&t.jsx("div",{className:"ws-agent-oneTap",children:d.actions.map(x=>t.jsx("button",{type:"button",onClick:()=>n(x.prompt),children:x.label},x.label))})]},d.key))]});if(e.type==="draft"){const d=e.draft;return t.jsxs("div",{className:"ws-agent-draft",children:[e.text&&t.jsx("p",{children:e.text}),t.jsxs("div",{className:"ws-agent-mail",children:[t.jsxs("div",{children:[t.jsx("span",{children:"To"}),d.to?t.jsx("b",{children:d.to_name?`${d.to_name} <${d.to}>`:d.to}):t.jsxs("em",{children:["No email on file for ",d.lead]})]}),t.jsxs("label",{children:[t.jsx("span",{children:"Subject"}),t.jsx("input",{value:w,onChange:x=>m(x.target.value),maxLength:255})]}),t.jsx("textarea",{value:U,onChange:x=>T(x.target.value),rows:8,"aria-label":"Email body"})]}),t.jsxs("div",{className:"ws-agent-actions",children:[t.jsxs("button",{type:"button",className:"is-primary",onClick:()=>c({...d,subject:w,body:U}),children:["Review & send from lead",t.jsx(Je,{size:14})]}),t.jsxs("button",{type:"button",onClick:()=>{var x;(x=navigator.clipboard)==null||x.writeText(`Subject: ${w}

${U}`),_(!0),setTimeout(()=>_(!1),1600)},children:[I?t.jsx(Qe,{size:14}):t.jsx(Wt,{size:14}),I?"Copied":"Copy"]})]})]})}if(e.type==="task"){const d=e.task;return t.jsxs("div",{className:"ws-agent-task",children:[e.text&&t.jsx("p",{children:e.text}),t.jsxs("div",{className:"ws-agent-taskcard",children:[t.jsx(Kt,{size:15}),t.jsxs("div",{children:[t.jsx("b",{children:d.title}),t.jsx("small",{children:[d.due?"Due "+new Date(d.due+"T12:00:00").toLocaleDateString(void 0,{weekday:"short",month:"short",day:"numeric"}):"No due date",d.lead].filter(Boolean).join(" · ")})]})]}),e.done?t.jsx("p",{className:"ws-agent-note",children:e.done==="added"?"Added to your tasks.":"Skipped."}):t.jsxs("div",{className:"ws-agent-actions",children:[t.jsx("button",{type:"button",className:"is-primary",onClick:()=>f(e),children:"Add task"}),t.jsx("button",{type:"button",onClick:()=>g(e.id),children:"Not now"})]})]})}return t.jsxs("div",{className:"ws-agent-answer",children:[e.type==="answer"&&e.steps&&e.steps.length>0&&t.jsxs("details",{className:"ws-agent-steps",children:[t.jsx("summary",{children:e.steps.length===1?e.steps[0]:`Did ${e.steps.length} things`}),t.jsx("ul",{children:e.steps.map((d,x)=>t.jsx("li",{children:d},x))})]}),t.jsx("p",{children:e.text}),k>1&&C&&t.jsxs("div",{className:"ws-agent-actions",children:[t.jsxs("button",{type:"button",className:"is-primary",onClick:C,children:[t.jsx(Qe,{size:14}),"Confirm all ",k]}),t.jsx("small",{className:"ws-agent-note",children:"Or check and confirm each card below."})]})]})}const wt=document.getElementById("ws-agent"),vt=document.getElementById("ws-agent-config");wt&&vt&&Ot.createRoot(wt).render(t.jsx(gn,{config:JSON.parse(vt.textContent||"{}")}));
